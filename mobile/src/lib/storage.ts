/** The small key-value store the offline cache and queue need; AsyncStorage in the app, a Map in tests. */
export interface KeyValueStore {
    getItem(key: string): Promise<string | null>;
    setItem(key: string, value: string): Promise<void>;
    removeItem(key: string): Promise<void>;
}

export function memoryStore(): KeyValueStore & { dump(): Record<string, string> } {
    const map = new Map<string, string>();
    return {
        async getItem(key) {
            return map.get(key) ?? null;
        },
        async setItem(key, value) {
            map.set(key, value);
        },
        async removeItem(key) {
            map.delete(key);
        },
        dump: () => Object.fromEntries(map),
    };
}
