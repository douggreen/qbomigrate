# QBO Migrate

A PHP CLI tool to migrate data between QuickBooks Online (QBO) accounts.

## Why This Tool Exists

Intuit does NOT support direct QBO-to-QBO data migration. If you need to move your accounting data from one QuickBooks Online company to another (e.g., restructuring, splitting a business, or moving to a new account), you're typically left with manual data entry or expensive third-party services.

This tool automates the export and import process via the QBO API.

## Requirements

- PHP 8.1 or higher
- Composer
- An Intuit Developer account (free)
- Two QBO companies (source and destination)

## Installation

1. Clone the repository:

   ```bash
   git clone https://github.com/yourusername/qbomigrate.git
   cd qbomigrate
   ```

2. Install dependencies:

   ```bash
   composer install
   ```

3. Copy the example environment file:

   ```bash
   cp .env.example .env
   ```

## OAuth Setup (Required)

Before using this tool, you must create an Intuit Developer app to get OAuth credentials. This is a one-time setup.

### Step 1: Create an Intuit Developer Account

1. Go to https://developer.intuit.com
2. Click "Sign Up" (or "Sign In" if you have an account)
3. Complete the registration process

### Step 2: Create an App

1. Go to https://developer.intuit.com/app/developer/dashboard
2. Click "Create API keys"
3. Under "Sample Workspace", click the **+** button to create a new app
4. Enter app name (e.g., "Migrate")
5. Select "QuickBooks Online and Payments" for app type
6. Select **com.intuit.quickbooks.accounting** for permissions (you don't need payment)
7. Click "Create app"

### Step 3: Configure Your App

1. In your app's dashboard, go to "Keys & credentials"
2. Note your **Client ID** and **Client Secret** (you'll need these)
3. Under "Redirect URIs", add:
   ```
   http://localhost:8585/callback
   ```
4. Click "Save"

### Step 4: Configure the Tool

Edit your `.env` file with your OAuth credentials. You only need ONE app - use the same credentials for both:

```bash
# Use the same credentials for both (you choose which company during auth)
SOURCE_CLIENT_ID=your_client_id
SOURCE_CLIENT_SECRET=your_client_secret

DEST_CLIENT_ID=your_client_id
DEST_CLIENT_SECRET=your_client_secret
```

## Usage

### Authenticate with QuickBooks

Before exporting or importing, you must authenticate with both QBO accounts.

**Authenticate the source account:**

```bash
./bin/qbomigrate auth source
```

This will:
1. Open your browser to the Intuit authorization page
2. Ask you to sign in to QuickBooks
3. Ask you to authorize the app
4. Redirect back to the tool to complete authentication

**Authenticate the destination account:**

```bash
./bin/qbomigrate auth dest
```

Repeat the same process, but sign in to your destination QBO company.

**Check authentication status:**

```bash
./bin/qbomigrate auth source --status
./bin/qbomigrate auth dest --status
```

**Revoke authentication:**

```bash
./bin/qbomigrate auth source --revoke
```

### Export Data

*Coming in Phase 2*

```bash
./bin/qbomigrate export all
```

### Import Data

*Coming in Phase 3*

```bash
./bin/qbomigrate import all
```

## Data Storage

The tool stores data locally in the `data/` directory:

- `data/tokens/` - OAuth tokens (automatically managed)
- `data/export/` - Exported data from source account
- `data/mappings/` - ID mappings between source and destination

**Important:** The `data/` directory contains sensitive information and is excluded from git via `.gitignore`.

## Known Limitations

Some QBO data cannot be migrated via the API:

1. **Custom Reports** - Reports and saved report configurations cannot be exported via the API. You'll need to recreate these manually.

2. **Reconciliation Dates** - The API provides reconciliation status (cleared/not cleared) but not the date when transactions were reconciled.

3. **Bank Connections** - Bank feeds and connections must be re-established manually in the destination account.

4. **Audit Log** - Transaction history and audit trails do not transfer.

5. **Attachments** - File attachments can be migrated but may require additional processing time.

6. **User Permissions** - User access and roles must be configured manually in the destination.

## Troubleshooting

### "Missing OAuth credentials" error

Make sure your `.env` file contains the correct `SOURCE_CLIENT_ID`, `SOURCE_CLIENT_SECRET`, `DEST_CLIENT_ID`, and `DEST_CLIENT_SECRET` values.

### "Failed to start callback server" error

The tool needs port 8585 to receive the OAuth callback. Make sure:
- No other application is using port 8585
- Your firewall allows local connections on this port

You can use a different port with the `--port` option:

```bash
./bin/qbomigrate auth source --port=9090
```

Remember to add the new redirect URI (`http://localhost:9090/callback`) to your Intuit app settings.

### Browser doesn't open automatically

If your browser doesn't open, copy the URL shown in the terminal and paste it into your browser manually.

### Token expired errors

OAuth tokens expire after a set period. The tool automatically refreshes tokens when possible. If you see persistent token errors, re-authenticate:

```bash
./bin/qbomigrate auth source --revoke
./bin/qbomigrate auth source
```

## License

This project is licensed under the GNU General Public License v3.0 - see the [LICENSE](LICENSE) file for details.

## Contributing

Contributions are welcome! Please feel free to submit a Pull Request.
