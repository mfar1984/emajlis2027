import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { FloorEditor } from '../floor';
import type { FloorDefaults, FloorItem, Need } from '../floor';
import { inShell, Page } from '../layout';
import { useMe, useText } from '../lib';
import { Card, Field, Icon, Sheet, Switch } from '../ui';

type Props = { id: number | null; values: { name: string; published: boolean; items: FloorItem[] }; floor: FloorDefaults };

export default function HallForm({ id, values, floor }: Props) {
    const { t } = useText();
    const me = useMe();
    const [deleting, setDeleting] = useState(false);
    const [need, setNeed] = useState<Need>({ guests: null, seats: null });
    const { data, setData, post, put, processing, errors } = useForm(values);
    const locked = !me.may(id ? 'halls.edit' : 'halls.add');
    const problem = Object.entries(errors).find(([field]) => field.startsWith('items'))?.[1];

    return (
        <Page title={id ? values.name : t('halls.add')} about={id ? undefined : t('halls.add_about')} back={{ href: '/admin/halls', label: t('modules.halls.name') }}>
            <form
                style={{ display: 'contents' }}
                onSubmit={(event) => {
                    event.preventDefault();
                    if (id) put(`/admin/halls/${id}`, { preserveScroll: true });
                    else post('/admin/halls');
                }}
            >
                <FloorEditor items={data.items} defaults={floor} need={need} onNeed={setNeed} locked={locked} error={problem} onChange={(items) => setData('items', items)}>
                    <Card>
                        <div className="box fields">
                            <Field label={t('halls.name')} required maxLength={80} disabled={locked} placeholder={t('halls.name_example')} value={data.name} error={errors.name} onChange={(event) => setData('name', event.target.value)} />
                            <Switch label={t('halls.published')} about={t('halls.published_about')} disabled={locked} checked={data.published} onChange={(on) => setData('published', on)} />
                        </div>
                    </Card>
                </FloorEditor>

                {!locked && (
                    <div className="savebar">
                        {id && me.may('halls.delete') && (
                            <button type="button" className="button danger push" onClick={() => setDeleting(true)}>
                                <Icon name="trash" />
                                {t('common.delete')}
                            </button>
                        )}
                        <Link className="button" href="/admin/halls">{t('common.cancel')}</Link>
                        <button className="button primary" disabled={processing}>{t('common.save')}</button>
                    </div>
                )}
            </form>

            {deleting && (
                <Sheet title={t('common.delete')} onClose={() => setDeleting(false)}>
                    <p>{t('halls.delete_confirm', { name: values.name })}</p>
                    <div className="row after">
                        <button type="button" className="button danger primary" onClick={() => router.delete(`/admin/halls/${id}`)}>{t('common.delete')}</button>
                        <button type="button" className="button" onClick={() => setDeleting(false)}>{t('common.cancel')}</button>
                    </div>
                </Sheet>
            )}
        </Page>
    );
}

HallForm.layout = inShell;
