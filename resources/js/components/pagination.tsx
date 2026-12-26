import { Link } from '@inertiajs/react';

export type Paginated<T> = {
    data: T[];
    total: number;
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export default function Pagination({ page }: { page: Paginated<unknown> }) {
    if (page.last_page <= 1) {
        return null;
    }

    return (
        <nav
            aria-label="Pages"
            className="mt-4 flex items-center justify-center gap-3"
        >
            {page.prev_page_url && (
                <Link
                    href={page.prev_page_url}
                    className="rounded-full border bg-card px-4 py-2"
                >
                    Précédente
                </Link>
            )}
            <span className="text-muted-foreground">
                Page {page.current_page} sur {page.last_page}
            </span>
            {page.next_page_url && (
                <Link
                    href={page.next_page_url}
                    className="rounded-full border bg-card px-4 py-2"
                >
                    Suivante
                </Link>
            )}
        </nav>
    );
}
