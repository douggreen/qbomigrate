# Known Limitations

This document describes the limitations of migrating data between QuickBooks Online accounts using the QBO API.

## API Limitations

These limitations are imposed by the QuickBooks Online API and cannot be worked around.

### Custom Reports

**What doesn't migrate:** Saved reports, custom report configurations, and report templates.

**Why:** The QBO API does not provide access to custom report definitions. Reports are tied to the specific company and cannot be exported.

**Workaround:** Manually recreate your custom reports in the destination account. Consider documenting your report configurations before migration.

### Reconciliation Dates

**What doesn't migrate:** The specific date when a transaction was reconciled.

**Why:** The API provides a reconciliation status flag (reconciled/not reconciled) but not the reconciliation date or the bank statement it was reconciled against.

**What does migrate:** The reconciliation status itself (whether a transaction is marked as reconciled).

**Impact:** Your historical reconciliation reports may show different dates in the destination account. Bank statement balances may need to be re-verified.

### Bank Connections

**What doesn't migrate:** Bank feed connections, automatic transaction downloads, and bank rules.

**Why:** Bank connections involve secure credentials between QuickBooks and your financial institution. These cannot be transferred between accounts.

**Workaround:** After migration, reconnect your banks in the destination account:
1. Go to Banking > Connect account
2. Re-enter your bank credentials
3. Match historical transactions that were imported

### Audit Log / Transaction History

**What doesn't migrate:** The history of who created or modified transactions and when.

**Why:** Audit logs are internal records maintained by QuickBooks for security and compliance. They cannot be accessed or replicated via the API.

**Impact:** Your destination account will show all transactions as created at the time of import, with no history of previous modifications.

### User Accounts and Permissions

**What doesn't migrate:** User invitations, roles, and access permissions.

**Why:** User accounts are tied to Intuit accounts and company-level security settings.

**Workaround:** Manually invite users to the destination account and configure their roles.

### Company Settings

**What doesn't migrate:** Many company-level settings including:
- Company logo
- Invoice templates and customizations
- Email templates
- Sales form settings
- Some preferences

**Workaround:** Configure these settings manually in the destination account before or after migration.

## Data Limitations

### Duplicate Detection

The tool uses a combination of fields to detect duplicates when importing:
- Transaction date
- Total amount
- Document number (invoice number, check number, etc.)

**Limitation:** Transactions with identical values in these fields may be incorrectly flagged as duplicates, even if they're legitimate separate transactions.

**Recommendation:** Review the duplicate report after import and manually handle any false positives.

### ID References

QuickBooks assigns internal IDs to all entities (customers, invoices, etc.). These IDs are unique to each company and cannot be preserved during migration.

**What this means:**
- The tool maintains a mapping between old and new IDs
- References between entities (e.g., invoice to customer) are automatically updated
- External systems that reference QBO IDs will need to be updated

### Large File Attachments

**Limitation:** Attachments larger than 25MB cannot be uploaded via the API.

**Workaround:** Large files must be manually uploaded to the destination account after migration.

### Historical Limits

**Limitation:** Some entities have limits on how far back data can be retrieved:
- Transaction lists: Generally no limit, but very old data may have inconsistencies
- Deleted transactions: Not accessible via API

### Currency and Multicurrency

**Limitation:** If the source account uses multicurrency features:
- Exchange rates are exported but may differ from current rates
- Some currency-specific fields may require manual verification

## Transaction-Specific Limitations

### Invoices

- **Invoice numbers:** May need to be adjusted if destination has existing invoices
- **Payment links:** Online payment links are not transferred

### Payments

- **Applied payments:** Payment applications to invoices are preserved
- **Payment processing fees:** Fee transactions may not link correctly

### Journal Entries

- **Automatic entries:** System-generated journal entries may behave differently
- **Recurring entries:** Recurring transaction schedules are not migrated

### Inventory

- **Quantity on hand:** Starting quantities may need manual adjustment
- **FIFO layers:** Cost layers are not preserved; costs are averaged

## Recommendations

### Before Migration

1. **Run reports:** Generate key reports in the source account for comparison
2. **Document customizations:** Note all custom settings, templates, and configurations
3. **Clean up data:** Delete or archive unnecessary data to speed up migration
4. **Test first:** Use sandbox accounts to test the migration process

### After Migration

1. **Verify totals:** Compare key totals (A/R, A/P, bank balances) between accounts
2. **Check references:** Verify that linked transactions (payments to invoices, etc.) are correct
3. **Reconnect banks:** Set up bank feeds in the destination account
4. **Invite users:** Add users and configure permissions
5. **Update integrations:** Update any external systems with new QBO credentials

### Ongoing Considerations

- Keep the source account accessible for reference during the transition period
- Plan for a cutoff date after which no new transactions are entered in the source
- Consider running both accounts in parallel briefly to verify the migration
