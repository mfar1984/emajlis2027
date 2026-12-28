import { Head } from '@inertiajs/react';

/* Halaman ini juga dipaparkan apabila data kongsi tiada, jadi teksnya datang terus daripada pelayan. */
export default function Error({ title, about, home }: { title: string; about: string; home: string }) {
    return (
        <main className="soon" style={{ minHeight: '100dvh' }}>
            <Head title={title} />
            <h1>{title}</h1>
            <p>{about}</p>
            <a className="button primary" style={{ marginTop: 14 }} href="/">
                {home}
            </a>
        </main>
    );
}
