import { usePage } from '@inertiajs/react';
import type { PasswordRule, Shared, Text } from './types';

function find(text: Text, key: string): string | string[] | undefined {
    let value: Text | string | string[] | undefined = text;

    for (const part of key.split('.')) {
        value = typeof value === 'object' && !Array.isArray(value) ? value[part] : undefined;
    }

    return typeof value === 'string' || Array.isArray(value) ? value : undefined;
}

export type Translate = (key: string, values?: Record<string, string | number>) => string;

/** Teks panel mengikut bahasa staf, daripada lang/{en,ms}/admin.php. */
export function useText() {
    const { text, locale, timezone } = usePage<Shared>().props;

    const t: Translate = (key, values = {}) => {
        const found = find(text, key);

        if (typeof found !== 'string') return key;

        // "satu|banyak", mengikut :n. Bahasa Melayu tidak membezakannya, jadi teksnya satu sahaja.
        const [one, many = one] = found.split('|');

        return (values.n === 1 ? one : many).replace(/:(\w+)/g, (match, name) => String(values[name] ?? match));
    };

    const lines = (key: string): string[] => {
        const found = find(text, key);

        return Array.isArray(found) ? found : [];
    };

    const format = (value: string | Date, options: Intl.DateTimeFormatOptions) =>
        new Intl.DateTimeFormat(locale === 'ms' ? 'ms-MY' : 'en-GB', { timeZone: timezone, ...options }).format(new Date(value));

    // Kunci hari dalam waktu Malaysia, bukan waktu peranti staf.
    const dayKey = (value: string | Date) => new Intl.DateTimeFormat('en-CA', { timeZone: timezone }).format(new Date(value));

    const day = (value: string) => {
        const key = dayKey(value);

        if (key === dayKey(new Date())) return t('common.today');
        if (key === dayKey(new Date(Date.now() - 86_400_000))) return t('common.yesterday');

        return format(value, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    };

    const time = (value: string) => format(value, { hour: 'numeric', minute: '2-digit', hour12: true });

    const ago = (value: string | null) => {
        if (!value) return t('common.never');

        const minutes = Math.floor((Date.now() - new Date(value).getTime()) / 60_000);

        if (minutes < 2) return t('common.now');
        if (minutes < 60) return t('common.minutes_ago', { n: minutes });
        if (minutes < 24 * 60) return t('common.hours_ago', { n: Math.floor(minutes / 60) });

        return format(value, { day: 'numeric', month: 'short', year: 'numeric' });
    };

    return { t, lines, format, day, dayKey, time, ago };
}

/** Petunjuk di bawah medan kata laluan baharu. */
export function usePasswordHint({ min, needs }: PasswordRule) {
    const { t } = useText();

    return [t('invitation.rule', { n: min }), needs.length ? t('invitation.needs', { needs: needs.map((need) => t(`invitation.need.${need}`)).join(', ') }) : t('invitation.tip')].join(' ');
}

export function useMe() {
    const me = usePage<Shared>().props.me!;

    return { ...me, may: (permission: string) => me.can.includes(permission) };
}
