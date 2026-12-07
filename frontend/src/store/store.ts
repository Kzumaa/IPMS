import { combineReducers, configureStore, type UnknownAction } from '@reduxjs/toolkit';
import authReducer from '../features/auth/authSlice';
import applicationReducer from '../features/application/store/applicationSlice';
import staffReducer from '../features/staff/store/staffSlice';
import requestReducer from '../features/request/store/requestSlice';
import paymentReducer from '../features/payment/store/paymentSlice';
import titleReducer from '../features/title/store/titleSlice';

const appReducer = combineReducers({
    auth: authReducer,
    application: applicationReducer,
    staff: staffReducer,
    request: requestReducer,
    payment: paymentReducer,
    title: titleReducer,
});

const rootReducer = (state: ReturnType<typeof appReducer> | undefined, action: UnknownAction) => {
    if (action.type === 'auth/logout/fulfilled' || action.type === 'auth/logout/rejected') {
        return appReducer(undefined, action);
    }
    return appReducer(state, action);
};

export const store = configureStore({
    reducer: rootReducer,
});

// Infer the `RootState` and `AppDispatch` types from the store itself
export type RootState = ReturnType<typeof store.getState>;
// Inferred type: {posts: PostsState, comments: CommentsState, users: UsersState}
export type AppDispatch = typeof store.dispatch;
