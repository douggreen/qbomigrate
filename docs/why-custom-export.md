# Why Custom Export vs. QBO Built-in Export

QuickBooks Online provides a built-in export feature at **Settings > Export Data**, but it is designed for reporting and backup - not for migrating data to another QBO account. This document explains why we need a custom API-based export for migration.

## QBO Built-in Export Limitations

### 1. Format is Human-Readable, Not Machine-Importable

The built-in export produces Excel/CSV files designed for humans to read:

```csv
Customer,Email,Phone,Balance
"Acme Corp","acme@example.com","555-1234","1500.00"
```

Our API export preserves the full data structure:

```json
{
  "DisplayName": "Acme Corp",
  "PrimaryEmailAddr": {"Address": "acme@example.com"},
  "PrimaryPhone": {"FreeFormNumber": "555-1234"},
  "Balance": 1500.00,
  "Id": "42",
  "SyncToken": "3",
  "BillAddr": {...},
  "ShipAddr": {...},
  "MetaData": {...}
}
```

### 2. No Relationship IDs

The built-in export uses names for references, which breaks when names aren't unique or have changed:

**Built-in export:**
```csv
Account,Parent Account
"Accounting","Legal & Professional Fees"
```

**Our export:**
```json
{
  "Name": "Accounting",
  "ParentRef": {"value": "12"},
  "FullyQualifiedName": "Legal & Professional Fees:Accounting"
}
```

The `ParentRef.value: "12"` lets us map old ID 12 to whatever new ID is assigned when we create "Legal & Professional Fees" in the destination account.

### 3. Row Limits

The built-in export has a **2,500 row limit** per export. Large companies with thousands of transactions must export in chunks by date range, and there's no guarantee of consistency between chunks.

Our API export handles pagination automatically and exports everything in one operation.

### 4. Data Loss

The built-in export loses critical data:

| Issue | Impact |
|-------|--------|
| Leading/trailing zeros stripped | Part numbers like `007` become `7` |
| Commas in data cause CSV parsing issues | "Smith, John" breaks column alignment |
| Rich text formatting lost | Invoice descriptions lose formatting |
| Nested data flattened | Multi-line addresses become single fields |
| Reference fields become text | Customer "Acme Corp" can't be matched if renamed |

### 5. Missing Entity Types

The built-in export covers basic lists but misses many API-accessible entities:

| Exportable via API | Built-in Export |
|-------------------|-----------------|
| All account types | Most accounts |
| All transaction types | Limited transactions |
| Attachments with files | No attachments |
| Tax Codes and Rates | Limited tax info |
| Classes and Departments | Limited |
| Custom fields | No |

### 6. No Re-Import Path

**The built-in export has no corresponding import.** You can export to Excel, but you cannot import that Excel back into QBO. Some third-party tools offer CSV import, but with significant limitations:

- Manual field mapping required
- No relationship preservation
- No duplicate detection
- No transaction linking (payments to invoices)

## What Our Export Provides

### Complete Data Fidelity

Every field returned by the QBO API is preserved:
- Entity IDs and SyncTokens
- All reference relationships (CustomerRef, AccountRef, ItemRef, etc.)
- Metadata (created/modified timestamps)
- Custom fields
- Multi-currency information
- Tax details

### Designed for Re-Import

Our JSON format is designed to be programmatically imported:

1. **ID Mapping**: Old IDs are preserved, and we create a mapping table when importing:
   ```json
   {"source_id": "42", "dest_id": "157", "entity": "Customer"}
   ```

2. **Reference Resolution**: When importing an Invoice, we look up the CustomerRef:
   - Source invoice has `CustomerRef.value: "42"`
   - Mapping shows source `42` = destination `157`
   - We create the invoice with `CustomerRef.value: "157"`

3. **Dependency Order**: We import in the correct order:
   - Level 1: Accounts, Terms, PaymentMethods, TaxCodes
   - Level 2: Customers, Vendors, Classes, Departments
   - Level 3: Items (which reference Accounts)
   - Level 4+: Transactions (which reference everything above)

### Duplicate Detection

We can detect if an entity already exists in the destination:
- Match by external ID or name
- Check transaction date + amount + document number
- Skip or update as appropriate

### Attachment Handling

We download actual attachment files and can re-upload them to the destination, linking them to the correct transactions.

## Summary

| Feature | Built-in Export | Our Export |
|---------|-----------------|------------|
| Format | Excel/CSV | JSON |
| Purpose | Reporting/Backup | Migration |
| Relationships | Names only | IDs preserved |
| Row limit | 2,500 | Unlimited |
| Data fidelity | Lossy | Complete |
| Re-importable | No | Yes |
| Attachments | No | Yes |
| Automatic | Manual chunks | One command |

The built-in export is useful for:
- Generating reports in Excel
- Creating backups for human review
- Ad-hoc data analysis

Our export is required for:
- Migrating to a new QBO account
- Preserving all relationships and references
- Automated, repeatable migration process
