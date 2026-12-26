import type { FieldSpec } from '@/components/crud';

export const customerFields: FieldSpec[] = [
    {
        name: 'type',
        label: 'Type',
        type: 'select',
        initial: 'individual',
        options: [
            { value: 'individual', label: 'Particulier' },
            { value: 'company', label: 'Entreprise' },
        ],
    },
    { name: 'name', label: 'Nom' },
    { name: 'contact_name', label: 'Personne à contacter' },
    { name: 'phone', label: 'Téléphone', type: 'tel' },
    { name: 'email', label: 'E-mail', type: 'email' },
    { name: 'address', label: 'Adresse' },
    {
        name: 'contact_preference',
        label: 'Préfère être contacté par',
        type: 'select',
        initial: 'email',
        options: [
            { value: 'email', label: 'E-mail' },
            { value: 'phone', label: 'Téléphone' },
            { value: 'sms', label: 'SMS' },
            { value: 'whatsapp', label: 'WhatsApp' },
        ],
    },
];
