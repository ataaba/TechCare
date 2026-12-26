<?php

namespace App\Domains\Identity\Enums;

enum Permission: string
{
    case ManageSettings = 'settings.manage';
    case ManageUsers = 'users.manage';
    case ManageAgencies = 'agencies.manage';
    case CreateCustomers = 'customers.create';
    case CreateTickets = 'tickets.create';
    case AssignTickets = 'tickets.assign';
    case WriteDiagnostics = 'diagnostics.write';
    case WriteWorkOrders = 'work_orders.write';
    case CreateQuotes = 'quotes.create';
    case DiscountQuotes = 'quotes.discount';
    case ControlQuality = 'quality.control';
    case IssueInvoices = 'invoices.issue';
    case RecordPayments = 'payments.record';
    case RefundPayments = 'payments.refund';
    case ManageStock = 'stock.manage';
    case ManageContracts = 'contracts.manage';
    case ManageProspects = 'prospects.manage';
    case ValidateCommissions = 'commissions.validate';
}
