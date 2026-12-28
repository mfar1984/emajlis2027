import { useId, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { usePage } from '@inertiajs/react';
import { useMe, useText } from './lib';
import { Card, Field, Sheet } from './ui';

/** Satu baris tetapan: label di kiri, kawalan di kanan. Field, Select, TextArea dan Switch mendapat susunan yang sama daripada CSS .rows. */
export function Row({ label, hint, top, children }: { label: string; hint?: string; top?: boolean; children: ReactNode }) {
    return (
        <div className={`line ${top ? 'top' : ''}`} role="group" aria-label={label}>
            <div>
                <b>{label}</b>
                {hint && <small>{hint}</small>}
            </div>
            <div>{children}</div>
        </div>
    );
}

export function Rows({ title, aside, note, footer, children }: { title: string; aside?: ReactNode; note?: string; footer?: ReactNode; children: ReactNode }) {
    return (
        <Card title={title} aside={aside} footer={footer}>
            {note && <p className="note lead">{note}</p>}
            <div className="rows">{children}</div>
        </Card>
    );
}

/** Muncul di bawah skrin hanya selepas ada yang diubah. */
export function SaveBar({ form, shown, busy, onUndo }: { form: string; shown: boolean; busy: boolean; onUndo: () => void }) {
    const { t } = useText();

    if (!shown) return null;

    return (
        <div className="savebar">
            <b className="push">{t('settings.unsaved')}</b>
            <button type="button" className="button" onClick={onUndo}>{t('settings.discard')}</button>
            <button className="button primary" form={form} disabled={busy}>{t('common.save')}</button>
        </div>
    );
}

type FrameProps = {
    form: { isDirty: boolean; processing: boolean; reset: () => void; clearErrors: () => void };
    submit: () => void;
    before?: ReactNode;
    after?: ReactNode;
    children: ReactNode;
};

/** Borang satu tab. "before" dan "after" ialah kotak yang tidak disimpan bersama borang ini. */
export function Frame({ form, submit, before, after, children }: FrameProps) {
    const { t } = useText();
    const mayEdit = useMe().may('settings.edit');
    const id = useId();

    return (
        <>
            {!mayEdit && <p className="note">{t('settings.read_only')}</p>}
            {before}
            <form
                id={id}
                className="stack"
                onSubmit={(event) => {
                    event.preventDefault();
                    submit();
                }}
            >
                {children}
            </form>
            {after}
            <SaveBar form={id} shown={mayEdit && form.isDirty} busy={form.processing} onUndo={() => { form.reset(); form.clearErrors(); }} />
        </>
    );
}

/** Kata laluan staf sebelum kunci diubah atau sambungan diputuskan. */
export function PasswordCheck({ title, about, action, danger, ask, busy, onClose, onConfirm }: {
    title: string;
    about: string;
    action: string;
    danger?: boolean;
    /** Palsu apabila tetapan ini dimatikan. Popup itu kemudian hanya bertanya sekali lagi. */
    ask: boolean;
    busy: boolean;
    onClose: () => void;
    onConfirm: (password: string) => void;
}) {
    const { t } = useText();
    const { errors } = usePage().props;
    const [password, setPassword] = useState('');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        onConfirm(password);
    };

    return (
        <Sheet popup title={title} onClose={onClose}>
            <p>{about}</p>
            <form className="fields after" onSubmit={submit}>
                {ask && <Field label={t('integrations.confirm_label')} type="password" autoComplete="current-password" autoFocus required value={password} error={errors.current_password as string | undefined} onChange={(event) => setPassword(event.target.value)} />}
                <div className="row">
                    <button className={`button primary ${danger ? 'danger' : ''}`} disabled={busy}>{action}</button>
                    <button type="button" className="button" onClick={onClose}>{t('common.cancel')}</button>
                </div>
            </form>
        </Sheet>
    );
}
