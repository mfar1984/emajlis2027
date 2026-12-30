import type { IconName } from './icons';
import { useText } from './lib';
import type { Change, LogRow } from './types';
import type { Tone } from './ui';

const EVENT_ICONS: Record<string, IconName> = {
    login: 'shield', login_failed: 'alert', login_suspended: 'alert', login_locked: 'lock', login_code_failed: 'alert', login_recovery: 'shield', login_idle: 'out', logout: 'out',
    password_changed: 'lock', password_reset: 'lock', link_created: 'link', invitation_accepted: 'check',
    two_factor_on: 'shield', two_factor_off: 'shield', two_factor_reset: 'shield', two_factor_codes: 'shield',
    role_created: 'grid', role_updated: 'grid', role_deleted: 'trash', role_changed: 'grid',
    staff_deleted: 'trash', staff_suspended: 'cross', logs_exported: 'down',
    card_created: 'card', card_updated: 'card', card_deleted: 'trash', card_theme_created: 'tag', card_theme_updated: 'tag', card_theme_deleted: 'trash',
    song_created: 'song', song_updated: 'song', song_deleted: 'trash', song_category_created: 'tag', song_category_updated: 'tag', song_category_deleted: 'trash', song_licence_created: 'shield', song_licence_updated: 'shield', song_licence_deleted: 'trash',
    package_updated: 'cam', addon_updated: 'cam', filters_updated: 'cam',
    hall_created: 'plan', hall_updated: 'plan', hall_deleted: 'trash', hall_defaults_updated: 'plan',
    order_created: 'cart', order_paid: 'pay', order_cancelled: 'cross', order_expired: 'cross', order_refunded: 'undo', order_note_updated: 'cart', order_receipt_sent: 'mail',
    promotion_created: 'tag', promotion_updated: 'tag', promotion_deleted: 'trash', promotion_rewarded: 'pay',
    orders_exported: 'down', transactions_exported: 'down', webhook_retried: 'plug', webhook_connected: 'plug',
    event_created: 'ring', event_updated: 'ring', event_rights_updated: 'shield', event_deleted: 'trash', event_rsvp_added: 'users', event_rsvp_updated: 'users', event_rsvp_deleted: 'users', event_seating_updated: 'plan',
    event_album_updated: 'cam', event_album_warned: 'mail', event_album_last_warned: 'mail', event_album_deleted: 'trash', event_media_hidden: 'eye', event_media_shown: 'eye', event_media_deleted: 'trash', customer_deleted: 'trash', customer_verification_sent: 'mail', customer_blocked: 'cross', customers_exported: 'down',
    ticket_created: 'tick', ticket_replied: 'chat', ticket_resolved: 'check', ticket_reopened: 'undo', ticket_deleted: 'trash',
    attack_injection: 'shield', attack_probe: 'find', attack_webhook: 'alert', address_blocked: 'lock', address_opened: 'check',
    settings_updated: 'cog', integration_saved: 'plug', integration_tested: 'plug', payment_tested: 'pay', integration_removed: 'plug',
};

export const iconOf = (log: LogRow): IconName => EVENT_ICONS[log.event] ?? 'user';

export const toneOf = (log: LogRow): Tone => (log.status === 'bad' ? 'red' : '');

export function useLogText() {
    const { t } = useText();

    const actor = (log: LogRow) => log.actor ?? t(/^(login|attack_)/.test(log.event) ? 'logs.unknown' : 'logs.system');
    // Bagi tetapan dan integrasi, subjek ialah kunci tab. Bagi yang lain, ia nama staf atau kumpulan.
    const subject = (log: LogRow) => {
        if (log.event.startsWith('settings_')) return t(`settings.tabs.${log.subject}`);
        if (log.event.startsWith('integration_')) return t(`integrations.tabs.${log.subject}`);

        if (log.event.startsWith('addon_')) return t(`packages.${log.subject}.name`);

        return log.subject ?? '';
    };

    const sentence = (log: LogRow) => t(`logs.events.${log.event}`, { subject: subject(log) });

    const label = (field: string, event: string) => {
        if (event.startsWith('settings_')) return t(field === 'hidden_locales' ? 'settings.site_locales' : `settings.${field}`);
        if (/^(package|addon|filters)_/.test(event)) return t(`packages.${field}`);
        if (event.startsWith('hall_')) return t(`halls.${field}`);
        if (event.startsWith('order_')) return t(field === 'method' || field === 'reason' ? `transactions.${field}` : field === 'amount' ? 'orders.refund_amount' : `orders.${field}`);
        if (event.startsWith('promotion_')) return t(`promotions.${field}`);
        if (event.startsWith('event_')) return t(`events.${field}`);
        if (event.startsWith('customer_')) return t(`customers.${field}`);
        if (event.startsWith('song_')) return t(`songs.${field}`);
        if (event.startsWith('card_') && field !== 'name') return t(`cards.${field}`);
        if (event.startsWith('integration_')) return t(`integrations.${field}`);
        if (!field.startsWith('permissions.')) return t(`logs.fields.${field}`);

        const module = field.slice('permissions.'.length);

        return module === 'special' ? t('logs.fields.special') : t(`modules.${module}.name`);
    };

    const value = (change: Change, side: 'old' | 'new') => {
        const content = change[side];

        if (change.field === 'hidden_locales') return (content as string[] | null)?.length ? `${t('logs.fields.no')}: ${(content as string[]).join(', ')}` : t('logs.fields.yes');
        if (['idle_minutes', 'remind_months'].includes(change.field) && content === 0) return t('logs.fields.no');
        if (change.field === 'plan') return content ? t(content === 'card' ? 'events.card_only' : `orders.plans.${content}`) : t('events.not_open');
        if (change.field === 'album_view') return t(`events.album_views.${content}`);
        if (typeof content === 'boolean') return t(content ? 'logs.fields.yes' : 'logs.fields.no');

        if (change.field === 'tones' || change.field === 'markers') return (content as string[]).join(', ') || t('logs.empty');

        if (Array.isArray(content)) {
            const names = content.map((item) => (change.field === 'permissions.special' ? t(`special.${item}.name`) : t(`actions.${item}`)));

            return names.join(', ') || t('logs.empty');
        }

        if (change.field === 'applies_to') return content ? t(`promotions.applies.${content}`) : '';
        if (change.field === 'method' && content) return t(`transactions.methods.${content}`);
        if ((change.field === 'total' || change.field === 'discount') && content !== null) return `RM${content}`;

        return content === null ? '' : String(content);
    };

    return { actor, sentence, label, value };
}
