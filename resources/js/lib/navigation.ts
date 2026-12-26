import {
    Building2,
    ChartColumn,
    Target,
    MonitorSmartphone,
    Package,
    FileText,
    Coins,
    CalendarDays,
    CreditCard,
    History,
    LayoutDashboard,
    LifeBuoy,
    List,
    Palette,
    Percent,
    Settings,
    Shapes,
    ShieldCheck,
    TabletSmartphone,
    Ticket,
    UserRound,
    Users,
    UsersRound,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

export type NavEntry = {
    label: string;
    href: string;
    icon: LucideIcon;
    permission?: string;
};

/** N'ajouter une entrée qu'une fois sa page écrite (voir integration-backend.md). */
export const navigation: { title: string; items: NavEntry[] }[] = [
    {
        title: 'Atelier',
        items: [
            {
                label: 'Tableau de bord',
                href: '/dashboard',
                icon: LayoutDashboard,
            },
            { label: 'Dossiers', href: '/tickets', icon: Ticket },
            {
                label: 'Accueil tablette',
                href: '/accueil',
                icon: TabletSmartphone,
                permission: 'tickets.create',
            },
        ],
    },
    {
        title: 'Gestion',
        items: [
            { label: 'Planning', href: '/planning', icon: CalendarDays },
            {
                label: 'Stock',
                href: '/stock',
                icon: Package,
                permission: 'stock.manage',
            },
            {
                label: 'Contrats',
                href: '/contracts',
                icon: FileText,
                permission: 'contracts.manage',
            },
            {
                label: 'Prospects',
                href: '/prospects',
                icon: Target,
                permission: 'prospects.manage',
            },
            {
                label: 'Commissions',
                href: '/commissions',
                icon: Coins,
                permission: 'prospects.manage',
            },
            {
                label: 'Caisse',
                href: '/cash-register',
                icon: Wallet,
                permission: 'payments.record',
            },
            {
                label: 'Indicateurs',
                href: '/reports',
                icon: ChartColumn,
                permission: 'tickets.assign',
            },
        ],
    },
    {
        title: 'Clients',
        items: [
            {
                label: 'Clients',
                href: '/customers',
                icon: Users,
                permission: 'customers.create',
            },
        ],
    },
    {
        title: 'Entreprise',
        items: [
            {
                label: 'Paramètres',
                href: '/company',
                icon: Settings,
                permission: 'settings.manage',
            },
            {
                label: 'Agences',
                href: '/agencies',
                icon: Building2,
                permission: 'agencies.manage',
            },
            {
                label: 'Utilisateurs',
                href: '/users',
                icon: UsersRound,
                permission: 'users.manage',
            },
            { label: 'Catalogue', href: '/catalog/items', icon: List },
            {
                label: 'Catégories',
                href: '/catalog/categories',
                icon: Shapes,
                permission: 'settings.manage',
            },
            {
                label: 'Taxes',
                href: '/catalog/taxes',
                icon: Percent,
                permission: 'settings.manage',
            },
            {
                label: 'Journal',
                href: '/audit',
                icon: History,
                permission: 'settings.manage',
            },
            {
                label: 'Abonnement',
                href: '/subscription',
                icon: CreditCard,
                permission: 'settings.manage',
            },
            {
                label: 'Accès support',
                href: '/support-access',
                icon: LifeBuoy,
                permission: 'settings.manage',
            },
        ],
    },
    {
        title: 'Mon compte',
        items: [
            { label: 'Profil', href: '/settings/profile', icon: UserRound },
            {
                label: 'Sécurité',
                href: '/settings/security',
                icon: ShieldCheck,
            },
            { label: 'Apparence', href: '/settings/appearance', icon: Palette },
            {
                label: 'Sessions',
                href: '/settings/sessions',
                icon: MonitorSmartphone,
            },
        ],
    },
];

/** Le superadministrateur n'a pas d'entreprise : seulement la plateforme et son compte. */
export const platformNavigation: typeof navigation = [
    {
        title: 'Plateforme',
        items: [{ label: 'Entreprises', href: '/platform', icon: Building2 }],
    },
    ...navigation.filter((group) => group.title === 'Mon compte'),
];
