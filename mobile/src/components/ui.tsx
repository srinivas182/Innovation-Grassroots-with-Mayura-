import type { ReactNode } from 'react';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, StyleSheet, Text, View, type TextProps } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

/**
 * S16.4 The app's building blocks. Text grows with the phone's font setting, touch targets are at
 * least 44 points, and every control has a screen-reader label.
 */

export const colors = {
    brand: '#0F766E',
    text: '#111827',
    muted: '#4B5563',
    border: '#E5E7EB',
    bg: '#FFFFFF',
    surface: '#F9FAFB',
    warning: '#B45309',
    danger: '#B91C1C',
    success: '#15803D',
};

export function Screen({ children, refreshing, onRefresh }: { children: ReactNode; refreshing?: boolean; onRefresh?: () => void }) {
    return (
        <SafeAreaView style={styles.safe} edges={['left', 'right']}>
            <ScrollView
                contentContainerStyle={styles.screen}
                refreshControl={onRefresh ? <RefreshControl refreshing={refreshing ?? false} onRefresh={onRefresh} /> : undefined}
            >
                {children}
            </ScrollView>
        </SafeAreaView>
    );
}

export function Title({ children }: { children: ReactNode }) {
    return (
        <Text style={styles.title} accessibilityRole="header">
            {children}
        </Text>
    );
}

export function Heading({ children }: { children: ReactNode }) {
    return (
        <Text style={styles.heading} accessibilityRole="header">
            {children}
        </Text>
    );
}

export function Body({ children, muted, style, ...rest }: TextProps & { children: ReactNode; muted?: boolean }) {
    return (
        <Text style={[styles.body, muted && styles.muted, style]} {...rest}>
            {children}
        </Text>
    );
}

export function Card({ children, onPress, label }: { children: ReactNode; onPress?: () => void; label?: string }) {
    if (onPress) {
        return (
            <Pressable
                onPress={onPress}
                accessibilityRole="button"
                accessibilityLabel={label}
                style={({ pressed }) => [styles.card, pressed && styles.pressed]}
            >
                {children}
            </Pressable>
        );
    }
    return <View style={styles.card}>{children}</View>;
}

export function Button({
    title,
    onPress,
    variant = 'primary',
    disabled,
    label,
}: {
    title: string;
    onPress: () => void;
    variant?: 'primary' | 'outline' | 'danger';
    disabled?: boolean;
    label?: string;
}) {
    return (
        <Pressable
            onPress={onPress}
            disabled={disabled}
            accessibilityRole="button"
            accessibilityLabel={label ?? title}
            accessibilityState={{ disabled }}
            style={({ pressed }) => [
                styles.button,
                variant === 'outline' && styles.outline,
                variant === 'danger' && styles.danger,
                (pressed || disabled) && styles.pressed,
            ]}
        >
            <Text style={[styles.buttonText, variant === 'outline' && styles.outlineText]}>{title}</Text>
        </Pressable>
    );
}

export function Badge({ children, tone = 'info' }: { children: ReactNode; tone?: 'info' | 'success' | 'warning' | 'neutral' }) {
    const color = { info: colors.brand, success: colors.success, warning: colors.warning, neutral: colors.muted }[tone];
    return <Text style={[styles.badge, { color, borderColor: color }]}>{children}</Text>;
}

export function Loading() {
    return <ActivityIndicator accessibilityLabel="Loading" style={{ marginTop: 24 }} />;
}

/** Shown when the screen is the copy saved on the phone. */
export function OfflineNote({ offline, savedAt }: { offline: boolean; savedAt: string | null }) {
    if (!offline) return null;
    return (
        <Text style={styles.offline} accessibilityRole="alert">
            No connection. Showing what was saved{savedAt ? ` on ${new Date(savedAt).toLocaleString()}` : ''}.
        </Text>
    );
}

export function ErrorNote({ message }: { message?: string | null }) {
    if (!message) return null;
    return (
        <Text style={styles.error} accessibilityRole="alert">
            {message}
        </Text>
    );
}

export const rand = (n: number | null | undefined) => (n === null || n === undefined ? '' : `R${Math.round(n).toLocaleString('en-ZA')}`);

export const styles = StyleSheet.create({
    safe: { flex: 1, backgroundColor: colors.bg },
    screen: { padding: 16, gap: 12 },
    title: { fontSize: 24, fontWeight: '700', color: colors.text },
    heading: { fontSize: 18, fontWeight: '600', color: colors.text, marginTop: 8 },
    body: { fontSize: 16, lineHeight: 22, color: colors.text },
    muted: { color: colors.muted },
    card: { borderWidth: 1, borderColor: colors.border, borderRadius: 12, padding: 14, gap: 6, backgroundColor: colors.bg, minHeight: 44 },
    pressed: { opacity: 0.6 },
    button: { backgroundColor: colors.brand, borderRadius: 10, minHeight: 44, paddingHorizontal: 16, alignItems: 'center', justifyContent: 'center' },
    outline: { backgroundColor: colors.bg, borderWidth: 1, borderColor: colors.brand },
    danger: { backgroundColor: colors.danger },
    buttonText: { color: '#FFFFFF', fontSize: 16, fontWeight: '600' },
    outlineText: { color: colors.brand },
    badge: { alignSelf: 'flex-start', borderWidth: 1, borderRadius: 999, paddingHorizontal: 8, paddingVertical: 2, fontSize: 13, overflow: 'hidden' },
    offline: { backgroundColor: '#FEF3C7', color: '#78350F', padding: 10, borderRadius: 8, fontSize: 14 },
    error: { color: colors.danger, fontSize: 14 },
    input: { borderWidth: 1, borderColor: colors.border, borderRadius: 10, minHeight: 44, paddingHorizontal: 12, fontSize: 16, color: colors.text },
    row: { flexDirection: 'row', alignItems: 'center', gap: 8, flexWrap: 'wrap' },
});
