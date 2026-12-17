<?php

namespace App\Support;

/** Single source of truth for permissions and default role grants. */
final class Permissions
{
    public const ALL = [
        'dashboard.view' => 'View dashboard',
        'dashboard.financials' => 'View capital, profit and business value',
        'capital.view' => 'View capital',
        'capital.manage' => 'Record capital / withdrawals / profit distribution',
        'partners.view' => 'View partners',
        'partners.manage' => 'Manage partners',
        'cash.view' => 'View cash accounts',
        'cash.manage' => 'Record internal cash transfers / manage cash accounts',
        'cash.reconcile' => 'Physical cash reconciliation',
        'borrowers.view' => 'View borrowers',
        'borrowers.view_all' => 'View ALL borrowers (not only assigned)',
        'borrowers.create' => 'Add borrowers',
        'borrowers.edit' => 'Edit borrowers',
        'documents.view' => 'View sensitive identity documents',
        'documents.upload' => 'Upload / verify documents',
        'loans.view' => 'View loans',
        'loans.view_all' => 'View ALL loans (not only assigned)',
        'loans.create' => 'Create / edit loan drafts',
        'loans.approve' => 'Approve loans',
        'loans.disburse' => 'Record loan disbursement',
        'loans.restructure' => 'Restructure loans',
        'loans.write_off' => 'Write off loans',
        'loans.waive' => 'Approve interest / principal waivers & settlements',
        'repayments.view' => 'View repayments',
        'repayments.create' => 'Record collections / repayments',
        'repayments.manual_allocation' => 'Manually split principal / interest',
        'collections.view' => 'View collection calendar & overdue',
        'followups.create' => 'Add follow-up notes',
        'expenses.view' => 'View expenses',
        'expenses.create' => 'Record expenses',
        'expenses.approve' => 'Approve expenses',
        'agreements.view' => 'View agreements',
        'agreements.manage' => 'Generate agreements & capture signatures',
        'transactions.view' => 'View transactions / ledger',
        'transactions.reverse' => 'Reverse transactions',
        'reports.view' => 'View reports',
        'reports.export' => 'Export reports',
        'staff.manage' => 'Manage staff, roles & permissions',
        'audit.view' => 'View activity logs',
        'backups.manage' => 'Create / download backups',
        'settings.manage' => 'Manage settings',
        'periods.lock' => 'Lock accounting periods',
    ];

    public const ROLES = [
        'owner' => '*',
        // Read-only by default: no document access, no backups, no modification.
        'partner' => [
            'dashboard.view', 'dashboard.financials', 'capital.view', 'partners.view', 'cash.view',
            'borrowers.view', 'borrowers.view_all', 'loans.view', 'loans.view_all', 'repayments.view',
            'collections.view', 'expenses.view', 'agreements.view', 'transactions.view', 'reports.view', 'reports.export',
        ],
        // Assigned borrowers only; no capital / profit; cannot modify previous transactions.
        'staff' => [
            'dashboard.view', 'borrowers.view', 'loans.view', 'repayments.view', 'repayments.create',
            'collections.view', 'followups.create',
        ],
    ];
}
