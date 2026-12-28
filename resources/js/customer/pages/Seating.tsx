import { SeatingPlan } from '../../admin/event-tabs';
import type { SeatingData } from '../../admin/event-tabs';
import { useText } from '../../admin/lib';
import { Icon, Toast } from '../../admin/ui';

export default function Seating({ url, print, locked, data }: { url: string; print: string; locked: boolean; data: SeatingData }) {
    const { t } = useText();

    return (
        <>
            <div className="row" style={{ marginBottom: 14 }}>
                <a className="button" href={print} target="_blank" rel="noopener">
                    <Icon name="plan" />
                    {t('events.print')}
                </a>
                <small>{t('events.print_about')}</small>
            </div>
            <SeatingPlan url={url} locked={locked} data={data} />
            <Toast />
        </>
    );
}
