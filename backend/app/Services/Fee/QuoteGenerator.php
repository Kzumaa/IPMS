<?php

namespace App\Services\Fee;

use App\Models\Application;
use App\Models\FeeQuote;
use App\Models\FeeQuoteLine;
use App\Models\FeeRule;
use Illuminate\Support\Facades\DB;

class QuoteGenerator
{
    /**
     * Generate a new application-level fee quote, superseding any prior unpaid application quotes.
     * Allowed tokens: numbers, + - * / ( ), identifiers from metrics, functions: max,min,ceil,floor.
     */
    public function generate(
        Application $application,
        string $lawVersion,
        string $currency = 'VND',
        string $status = 'DRAFT'
    ): FeeQuote {
        return DB::transaction(function () use ($application, $lawVersion, $currency, $status) {
            // 1. Supersede any prior unpaid application-level quotes (never touch request quotes)
            FeeQuote::where('application_id', $application->id)
                ->whereNull('request_id')
                ->whereIn('status', ['DRAFT', 'PENDING', 'FINAL'])
                ->update(['status' => 'SUPERSEDED']);

            // 2. Fetch all fee rules & catalog for this law version
            $rules = FeeRule::where('law_version', $lawVersion)->get();
            $catalogs = \App\Models\FeeCatalog::where('law_version', $lawVersion)->get()->keyBy('code');

            // Ensure metrics relation is fresh
            $application->loadMissing('metrics');

            // 3. Create the new FeeQuote
            $quote = FeeQuote::create([
                'application_id' => $application->id,
                'version' => (FeeQuote::where('application_id', $application->id)->max('version') ?? 0) + 1,
                'currency' => $currency,
                'status' => $status,
                'law_version' => $lawVersion,
            ]);

            $totalAmount = 0;

            // 4. Iterate over rules and calculate fees (skip post-filing/post-grant *-REQ-* fees)
            foreach ($rules as $rule) {
                if (str_contains($rule->fee_code, '-REQ-')) {
                    continue;
                }

                $catalog = $catalogs[$rule->fee_code] ?? null;
                if (!$catalog) {
                    continue;
                }

                // Filter by app_type
                if ($catalog->app_type !== $application->app_type->value) {
                    continue;
                }

                $units = $this->evalUnits($rule->expression, $application->metrics);

                if ($units > 0) {
                    $amount = $units * $catalog->unit_price;
                    $totalAmount += $amount;

                    FeeQuoteLine::create([
                        'fee_quote_id' => $quote->id,
                        'fee_code' => $rule->fee_code,
                        'label' => $catalog->label,
                        'units' => $units,
                        'unit_price' => $catalog->unit_price,
                        'amount' => $amount,
                        'source' => 'AUTO',
                    ]);
                }
            }

            // 5. Update total amount
            $quote->update(['total_amount' => $totalAmount]);

            return $quote;
        });
    }

    /**
     * Safe recursive-descent evaluator for expressions like "max(0, claims_independent-1)".
     * Supports numbers, + - * / ( ), ternary ?:, metric identifiers, and functions: max, min, ceil, floor.
     */
    private function evalUnits(string $expr, $metrics): float
    {
        $vars = [
            'description_pages' => (float) ($metrics->description_pages ?? 0),
            'claims_independent' => (float) ($metrics->claims_independent ?? 0),
            'claims_total' => (float) ($metrics->claims_total ?? 0),
            'drawings_images' => (float) ($metrics->drawings_images ?? 0),
            'ipc_groups' => (float) ($metrics->ipc_groups ?? 0),
            'id_variants' => (float) ($metrics->id_variants ?? 0),
            'id_images_per_variant' => (float) ($metrics->id_images_per_variant ?? 0),
            'priority_count' => (float) ($metrics->priority_count ?? 0),
            'is_user_classified' => (float) ($metrics->is_user_classified ?? 0),
        ];

        $tokens = $this->tokenizeExpression($expr);
        if ($tokens === null || empty($tokens)) {
            return 0.0;
        }

        $pos = 0;
        try {
            $val = $this->parseTernary($tokens, $pos, $vars);
            if ($pos !== count($tokens)) {
                return 0.0;
            }
            return is_finite($val) ? max(0.0, (float) $val) : 0.0;
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    private function tokenizeExpression(string $expr): ?array
    {
        $tokens = [];
        $len = strlen($expr);
        $i = 0;

        while ($i < $len) {
            $ch = $expr[$i];
            if (ctype_space($ch)) {
                $i++;
                continue;
            }
            if (ctype_digit($ch) || ($ch === '.' && $i + 1 < $len && ctype_digit($expr[$i + 1]))) {
                $start = $i;
                $dotCount = 0;
                while ($i < $len && (ctype_digit($expr[$i]) || $expr[$i] === '.')) {
                    if ($expr[$i] === '.') {
                        $dotCount++;
                        if ($dotCount > 1) {
                            return null;
                        }
                    }
                    $i++;
                }
                $tokens[] = ['type' => 'num', 'val' => (float) substr($expr, $start, $i - $start)];
                continue;
            }
            if (ctype_alpha($ch) || $ch === '_') {
                $start = $i;
                while ($i < $len && (ctype_alnum($expr[$i]) || $expr[$i] === '_')) {
                    $i++;
                }
                $tokens[] = ['type' => 'ident', 'val' => substr($expr, $start, $i - $start)];
                continue;
            }
            if (in_array($ch, ['+', '-', '*', '/', '(', ')', ',', '?', ':'], true)) {
                $tokens[] = ['type' => 'op', 'val' => $ch];
                $i++;
                continue;
            }
            return null;
        }

        return $tokens;
    }

    private function parseTernary(array $tokens, int &$pos, array $vars): float
    {
        $cond = $this->parseAdditive($tokens, $pos, $vars);
        if ($pos < count($tokens) && $tokens[$pos]['val'] === '?') {
            $pos++;
            $trueExpr = $this->parseTernary($tokens, $pos, $vars);
            if ($pos >= count($tokens) || $tokens[$pos]['val'] !== ':') {
                throw new \InvalidArgumentException('Expected : in ternary');
            }
            $pos++;
            $falseExpr = $this->parseTernary($tokens, $pos, $vars);
            return abs($cond) > 1e-12 ? $trueExpr : $falseExpr;
        }
        return $cond;
    }

    private function parseAdditive(array $tokens, int &$pos, array $vars): float
    {
        $left = $this->parseMultiplicative($tokens, $pos, $vars);
        while ($pos < count($tokens) && in_array($tokens[$pos]['val'], ['+', '-'], true)) {
            $op = $tokens[$pos]['val'];
            $pos++;
            $right = $this->parseMultiplicative($tokens, $pos, $vars);
            $left = $op === '+' ? ($left + $right) : ($left - $right);
        }
        return $left;
    }

    private function parseMultiplicative(array $tokens, int &$pos, array $vars): float
    {
        $left = $this->parseUnary($tokens, $pos, $vars);
        while ($pos < count($tokens) && in_array($tokens[$pos]['val'], ['*', '/'], true)) {
            $op = $tokens[$pos]['val'];
            $pos++;
            $right = $this->parseUnary($tokens, $pos, $vars);
            if ($op === '*') {
                $left *= $right;
            } else {
                $left = abs($right) < 1e-12 ? 0.0 : ($left / $right);
            }
        }
        return $left;
    }

    private function parseUnary(array $tokens, int &$pos, array $vars): float
    {
        if ($pos < count($tokens) && in_array($tokens[$pos]['val'], ['+', '-'], true)) {
            $op = $tokens[$pos]['val'];
            $pos++;
            $val = $this->parseUnary($tokens, $pos, $vars);
            return $op === '-' ? -$val : $val;
        }
        return $this->parsePrimary($tokens, $pos, $vars);
    }

    private function parsePrimary(array $tokens, int &$pos, array $vars): float
    {
        if ($pos >= count($tokens)) {
            throw new \InvalidArgumentException('Unexpected end of expression');
        }

        $tok = $tokens[$pos];

        if ($tok['type'] === 'num') {
            $pos++;
            return $tok['val'];
        }

        if ($tok['val'] === '(') {
            $pos++;
            $val = $this->parseTernary($tokens, $pos, $vars);
            if ($pos >= count($tokens) || $tokens[$pos]['val'] !== ')') {
                throw new \InvalidArgumentException('Missing closing parenthesis');
            }
            $pos++;
            return $val;
        }

        if ($tok['type'] === 'ident') {
            $name = $tok['val'];
            $pos++;

            if ($pos < count($tokens) && $tokens[$pos]['val'] === '(') {
                $allowed = ['max', 'min', 'ceil', 'floor'];
                if (!in_array($name, $allowed, true)) {
                    throw new \InvalidArgumentException("Function not allowed: {$name}");
                }
                $pos++; // consume '('
                $args = [];
                if ($pos < count($tokens) && $tokens[$pos]['val'] !== ')') {
                    while (true) {
                        $args[] = $this->parseTernary($tokens, $pos, $vars);
                        if ($pos < count($tokens) && $tokens[$pos]['val'] === ',') {
                            $pos++;
                            continue;
                        }
                        break;
                    }
                }
                if ($pos >= count($tokens) || $tokens[$pos]['val'] !== ')') {
                    throw new \InvalidArgumentException('Missing closing parenthesis in call');
                }
                $pos++; // consume ')'

                if (empty($args)) {
                    return 0.0;
                }

                return match ($name) {
                    'max' => (float) max($args),
                    'min' => (float) min($args),
                    'ceil' => (float) ceil($args[0]),
                    'floor' => (float) floor($args[0]),
                };
            }

            if (array_key_exists($name, $vars)) {
                return $vars[$name];
            }

            throw new \InvalidArgumentException("Unknown variable: {$name}");
        }

        throw new \InvalidArgumentException('Unexpected token');
    }
}
