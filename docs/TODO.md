# TODO - QBO Migration Tool

## Phase 1: Core Infrastructure

:white_check_mark: Complete - OAuth, token storage, QuickBooks client with rate limiting

## Phase 2: Export Functionality

:white_check_mark: Complete - All type handlers created, export working

**Handlers created (in src/Type/):**
- TypeHandler.php - Abstract base class with DEPENDS_ON for dependency ordering
- TransactionHandler.php - Base for transaction types
- HierarchicalTrait.php - For parent-child hierarchies
- AccountHandler, CustomerHandler, VendorHandler, ItemHandler
- TermHandler, PaymentMethodHandler, TaxCodeHandler
- ClassHandler, DepartmentHandler
- InvoiceHandler, BillHandler, EstimateHandler, SalesReceiptHandler
- JournalEntryHandler, PaymentHandler
- AttachmentHandler

**Exporter features:**
- Autodiscovery of handlers via reflection
- Topological sort based on DEPENDS_ON for correct import order
- Exports organized by realm ID: data/export/{realmId}/

## Phase 3: Import Functionality

:white_check_mark: Complete - Import infrastructure created

**Files created (in src/Import/):**
- IdMapper.php - Stores old ID -> new ID mappings in data/mappings/{realmId}/
- Importer.php - Orchestrates import with duplicate detection

**ImportCommand features:**
- `qbomigrate import all` - Import all types in dependency order
- `qbomigrate import Customer` - Import specific type
- `--source-realm` - Specify which export to import from
- `--status` - Show import progress
- `--dry-run` - Validate without creating records
- Auto-detects source realm if only one export exists

**Remaining work:**
- [ ] Test with real QBO sandbox accounts
- [ ] Handle hierarchical imports (parent before child)

## Phase 4: Polish

- [ ] Create src/Command/StatusCommand.php - Combined export/import status
- [ ] Create src/Command/ValidateCommand.php - Validate export before import
- [ ] Add progress bars for long operations

## Documentation

:white_check_mark: README.md created
:white_check_mark: docs/oauth-setup.md created
:white_check_mark: docs/limitations.md created
:white_check_mark: docs/why-custom-export.md created

## Known Limitations

See docs/limitations.md for details:
- Custom reports cannot be exported via API
- Reconciliation dates not available (only cleared status)
- Bank connections must be re-established manually
- Attachments over 25MB need manual handling
