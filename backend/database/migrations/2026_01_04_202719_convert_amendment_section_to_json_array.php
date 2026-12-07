<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::statement("ALTER TABLE request_amendments DROP CONSTRAINT IF EXISTS chk_request_amendments_section");
        }

        // Add a temporary column
        Schema::table('request_amendments', function (Blueprint $table) {
            $table->json('section_temp')->nullable();
        });

        // Convert existing enum values to JSON arrays
        if ($driver === 'pgsql') {
            DB::statement("
                UPDATE request_amendments
                SET section_temp = json_build_array(section::text)
            ");
        } else {
            DB::table('request_amendments')
                ->select('request_id', 'section')
                ->orderBy('request_id')
                ->get()
                ->each(function ($row) {
                    $decoded = is_string($row->section) ? json_decode($row->section, true) : $row->section;
                    $value = is_array($decoded) ? $decoded : ($row->section !== null ? [$row->section] : []);
                    DB::table('request_amendments')
                        ->where('request_id', $row->request_id)
                        ->update(['section_temp' => json_encode($value)]);
                });
        }

        // Drop old section column
        Schema::table('request_amendments', function (Blueprint $table) {
            $table->dropColumn('section');
        });

        // Rename temp column to section
        Schema::table('request_amendments', function (Blueprint $table) {
            $table->renameColumn('section_temp', 'section');
        });

        // Make section non-nullable and set default
        if ($driver === 'pgsql') {
            DB::statement("
                ALTER TABLE request_amendments
                ALTER COLUMN section SET DEFAULT '[]'::json,
                ALTER COLUMN section SET NOT NULL
            ");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::getDriverName();

        // This is a destructive migration, down migration will set to first value
        Schema::table('request_amendments', function (Blueprint $table) {
            $table->string('section_temp', 50)->nullable();
        });

        // Extract first element from JSON array
        if ($driver === 'pgsql') {
            DB::statement("
                UPDATE request_amendments
                SET section_temp = section->>0
            ");
        } else {
            DB::table('request_amendments')
                ->select('request_id', 'section')
                ->orderBy('request_id')
                ->get()
                ->each(function ($row) {
                    $decoded = is_string($row->section) ? json_decode($row->section, true) : $row->section;
                    $first = is_array($decoded) ? ($decoded[0] ?? null) : $row->section;
                    DB::table('request_amendments')
                        ->where('request_id', $row->request_id)
                        ->update(['section_temp' => is_string($first) ? $first : null]);
                });
        }

        Schema::table('request_amendments', function (Blueprint $table) {
            $table->dropColumn('section');
        });

        Schema::table('request_amendments', function (Blueprint $table) {
            $table->renameColumn('section_temp', 'section');
        });

        // Recreate enum constraint
        if ($driver === 'pgsql') {
            DB::statement("
                ALTER TABLE request_amendments
                ALTER COLUMN section TYPE VARCHAR(50)
            ");
            DB::statement("
                ALTER TABLE request_amendments
                ADD CONSTRAINT chk_request_amendments_section
                CHECK (section IN ('BIBLIOGRAPHY','SPECIFICATION','CLAIMS','DRAWINGS','REPRESENTATIVE'))
            ");
        }
    }
};
