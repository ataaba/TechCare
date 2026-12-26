import type { MediaItem } from '@/components/media-gallery';
import type { TicketStatus } from '@/lib/tickets';

export type Ticket = {
    id: string;
    reference: string;
    status: TicketStatus;
    version: number;
    priority: string | null;
    requested_urgency: string | null;
    service_mode: string;
    address: string | null;
    description: string;
    availability: string | null;
    contact_name: string;
    contact_phone: string;
    contact_email: string;
    category_id: string;
    agency_id: string;
    technician_id: string | null;
    appointment_at: string | null;
    due_at: string | null;
    customer: { id: string; name: string };
    equipment: {
        brand: string | null;
        model: string | null;
        serial_number: string | null;
    } | null;
    category: { name: string } | null;
    technician: { name: string } | null;
    status_events: {
        id: string;
        to_status: TicketStatus;
        reason: string | null;
        created_at: string;
        author: { name: string } | null;
    }[];
    messages: {
        id: string;
        body: string;
        is_internal: boolean;
        created_at: string;
        author: { name: string } | null;
    }[];
    media: MediaItem[];
};

export type QuoteLine = {
    id: string;
    catalog_item_id: string | null;
    description: string;
    quantity_milli: number;
    unit_price: number;
    discount_bps: number;
    tax_rate_bps: number;
    net: number;
};
export type QuoteVersion = {
    id: string;
    number: number;
    status: string;
    total: number;
    subtotal: number;
    tax_total: number;
    lines: QuoteLine[];
};
export type Quote = { reference: string; versions: QuoteVersion[] };
export type CatalogItem = {
    id: string;
    name: string;
    unit_price: number;
    tax_id: string | null;
};
export type Tax = {
    id: string;
    name: string;
    rate_bps: number;
    is_default: boolean;
};
export type Reception = {
    id: string;
    reference: string;
    condition: string;
    accessories: string | null;
    returned_at: string | null;
    created_at: string;
};
export type Diagnostic = Partial<
    Record<
        | 'findings'
        | 'tests'
        | 'probable_cause'
        | 'parts'
        | 'labour'
        | 'risks'
        | 'report',
        string | null
    >
> & { estimated_days: number | null; fee: number | null };

export type CustodyTransfer = {
    id: string;
    from_location: string;
    to_location: string;
    note: string | null;
    created_at: string;
};
