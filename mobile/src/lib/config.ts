import Constants from 'expo-constants';

/** Where the platform lives. Set EXPO_PUBLIC_API_URL per build profile in eas.json. */
export const API_URL = process.env.EXPO_PUBLIC_API_URL ?? 'http://localhost:8000';

export const APP_VERSION = Constants.expoConfig?.version ?? '1.0.0';
