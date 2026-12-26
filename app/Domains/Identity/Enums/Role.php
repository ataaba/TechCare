<?php

namespace App\Domains\Identity\Enums;

/** Matrice des droits (backend.md, section 5). Le superadmin est un indicateur sur l'utilisateur. */
enum Role: string
{
    case Admin = 'admin';
    case Operations = 'operations';
    case Assistant = 'assistante';
    case Technician = 'technicien';
    case Cashier = 'caisse';
    case Sales = 'commercial';

    /** @return list<Permission> */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => Permission::cases(),
            self::Operations => [
                Permission::CreateCustomers, Permission::CreateTickets, Permission::AssignTickets,
                Permission::WriteDiagnostics, Permission::WriteWorkOrders, Permission::CreateQuotes,
                Permission::DiscountQuotes, Permission::ControlQuality, Permission::ManageStock, Permission::ManageContracts, Permission::ManageProspects,
            ],
            self::Assistant => [
                Permission::CreateCustomers, Permission::CreateTickets,
                Permission::CreateQuotes, Permission::IssueInvoices,
            ],
            self::Technician => [Permission::WriteDiagnostics, Permission::WriteWorkOrders],
            self::Cashier => [Permission::IssueInvoices, Permission::RecordPayments],
            self::Sales => [Permission::ManageContracts, Permission::ManageProspects],
        };
    }
}
