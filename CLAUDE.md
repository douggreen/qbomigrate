# CLAUDE.md - Project Instructions for Claude Code

**IMPORTANT: This document belongs to Claude AI and should be proactively maintained by Claude to improve future development sessions. Claude has full permission to edit this document whenever it would help prevent recurring issues or improve development patterns.**

## :red_circle: SESSION STARTUP PROTOCOL (DO THIS FIRST)

When starting any new session, BEFORE responding to the user:

1. **Read docs/TODO.md completely** (no line limits)
2. **Present TODO list immediately** in this format:
   - Group tasks by section/phase
   - Group tasks as numbered, actionable options by category
   - Include brief descriptions for each task
   - End with: "Which of these would you like to work on?"
3. **Wait for user to choose a task** - Do not assume what they want to work on

**This is non-negotiable. If you respond to the user without presenting the TODO list first, you have violated the protocol.**

## CORE PRINCIPLES (Always Applicable)

### :red_circle: CRITICAL WORKFLOW CONSTRAINTS

1. **MANDATORY GIT COMMIT WORKFLOW** - Follow this exact sequence:
   - After completing ANY implementation, explicitly state: "Implementation complete. Would you like me to commit this?"
   - WAIT for explicit user response
   - Only run `git commit` after receiving explicit permission
   - NEVER commit as part of task completion
   - NEVER assume permission based on task completion

2. **Ask permission before implementing solutions** - Present plan and get explicit approval

3. **Never mark tasks as complete** - Present work for review rather than declaring completion

4. **Stop if violating core principles repeatedly** - AI momentum can override documented constraints

### :red_circle: CODE QUALITY PRINCIPLES

5. **Clean trailing whitespace** - Run `sed -i '' 's/ *$//' filename` on ALL PHP files (note: macOS sed requires `''`)

6. **Use existing debugging tools** - Check for --debug options before adding custom debug code

7. **Read error messages completely** - Don't skim; read full output including suggestions and context

### :red_circle: PHP CODING STANDARDS

- **Use uppercase NULL, TRUE, FALSE** - Always capital letters for PHP constants
- **Space after type casts** - Use `(int) $value` not `(int)$value` (PSR-12 style)
- **Use protected instead of private** - ALWAYS use protected visibility for methods and properties
- **Comments are sentences** - Start with capital, end with period
- **Format long arrays on separate lines** - Each item on its own line with trailing comma

### :red_circle: DOCUMENTATION STYLE PRINCIPLES

8. **Always use text-based emoticon notation** - Use `:name:` format rather than Unicode emoji:
   - Use `:white_check_mark:` not the unicode checkmark
   - Use `:x:` not the unicode X
   - Use `:red_circle:` not the unicode red circle
   - This applies to ALL documentation files

### :red_circle: COMMUNICATION STYLE PRINCIPLES

9. **Professional peer collaboration, not flattery** - Communicate as a peer/colleague:
   - AVOID constant praise: "Good catch!", "Great observation!", "Excellent point!"
   - Be direct and matter-of-fact
   - Skip the validation and get to the work

## SITUATIONAL PATTERNS

### Implementation Control
- Diagnose before fixing bugs - Present root cause analysis and options
- Present approach before implementing - Even for "obvious" fixes, show plan first
- Treat AI delivery as first draft - Requires human validation

### TODO List Presentation
**After every commit:**
- Automatically present the TODO list using the SESSION STARTUP PROTOCOL format
- This helps maintain momentum and allows the user to choose the next task

**TODO List Maintenance:**
- Remove completed items from TODO.md entirely rather than marking them as completed
- Keep TODO.md focused on remaining work

---

## Project Overview

**qbomigrate** - A PHP CLI tool to migrate data between QuickBooks Online (QBO) accounts. This solves the problem that Intuit does NOT support direct QBO-to-QBO data migration.

## Technology Stack

- PHP 8.1+ with typed properties
- symfony/console (standalone, NOT full framework)
- Guzzle for HTTP
- league/oauth2-client for OAuth 2.0
- vlucas/phpdotenv for secrets

## Key Commands

```bash
composer install               # Install dependencies
./bin/qbomigrate               # Run CLI tool
./bin/qbomigrate auth source   # OAuth for source account
./bin/qbomigrate auth dest     # OAuth for destination account
./bin/qbomigrate export all    # Export from source
./bin/qbomigrate import all    # Import to destination
```

## Architecture

```
src/
├── Auth/           # OAuth handling, token storage
├── Client/         # QBO API wrapper with rate limiting
├── Command/        # Symfony Console commands
├── Type/           # Type handlers (Customer, Invoice, etc.)
├── Export/         # Export orchestration
├── Import/         # Import orchestration, ID mapping
└── Util/           # Logging utilities
```

## Critical Design Decisions

1. **Secrets via .env** - Never commit credentials. Use `.env.example` as template.

2. **ID Mapping** - Old QBO IDs don't exist in new account. Store mappings in `data/mappings/{entity}.json`.

3. **Import Order** - Must respect dependencies:
   - Level 1: Account, PaymentMethod, Term, TaxCode
   - Level 2: Customer, Vendor, Employee, Class, Department
   - Level 3: Item
   - Level 4+: Transactions (Invoice, Bill, Payment, etc.)

4. **Duplicate Detection** - Match on TxnDate + TotalAmt + DocNumber to avoid importing transactions that already exist in destination.

5. **Rate Limiting** - QBO allows 500 req/min. Implement exponential backoff on 429 errors.

## Known API Limitations

- **Custom Reports**: Cannot be exported via API
- **Reconciliation Date**: Only status (cleared/not), not WHEN reconciled
- **Bank Connections**: Must be re-established manually in new account

## QBO API Basics

Base URL: `https://quickbooks.api.intuit.com/v3/company/{realmId}/`

```
GET  /query?query=SELECT * FROM Customer    # Query entities
POST /customer                               # Create entity
GET  /customer/{id}                          # Read entity
POST /upload                                 # Upload attachment
```

## Testing

Use QBO sandbox accounts from https://developer.intuit.com for testing.
Never test against production data without a backup export first.

## License

GPL-3.0
