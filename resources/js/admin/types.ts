import type { IconName } from './icons';

export type Text = { [key: string]: string | string[] | Text };

type ChangeValue = string | number | boolean | string[] | null;

export type Change = { field: string; old: ChangeValue; new: ChangeValue };

export type LogRow = {
    id: number;
    event: string;
    status: 'ok' | 'bad' | null;
    actor: string | null;
    subject: string | null;
    changes: Change[];
    ip: string | null;
    /** Alamat seperti dalam senarai sekatan: IPv4, atau rangkaian /64 bagi IPv6. */
    address: string | null;
    device: string | null;
    at: string;
};

export type PrivateLink = { url: string; name: string; sent: boolean; mail: boolean; isNew: boolean };

/** Peraturan kata laluan staf semasa. */
export type PasswordRule = { min: number; needs: ('mixed' | 'numbers' | 'symbols')[] };

export type ConnectionState = 'off' | 'untested' | 'connected' | 'failed';
/** Keputusan ujian terakhir satu sambungan. "reason" hanya untuk SMTP yang gagal. */
export type Status = { state: ConnectionState; detail: string | null; reason: string | null; at: string | null };

export type Shared = {
    site: { name: string; url: string; locale: string };
    locale: string;
    locales: Record<string, string>;
    timezone: string;
    text: Text;
    me: { id: number; name: string; email: string; role: string; can: string[] } | null;
    /** Minit sebelum log keluar automatik. 0 bermaksud tidak dihidupkan. */
    idle: number;
    nav: { group: string; items: { key: string; icon: IconName }[] }[];
};

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: Shared;
        flashDataType: { done?: string; link?: PrivateLink; codes?: string[] };
    }
}
