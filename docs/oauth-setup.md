# OAuth Setup Guide

This guide walks you through setting up OAuth credentials for the QBO Migration Tool. OAuth is required to securely connect to your QuickBooks Online accounts.

## Overview

The tool needs to connect to two QBO accounts:
- **Source account** - The account you're migrating data FROM
- **Destination account** - The account you're migrating data TO

You'll create an "app" in the Intuit Developer portal that gives you credentials to access the QBO API.

## Prerequisites

- A web browser
- Access to both QBO accounts (you'll need to sign in during authorization)
- About 15 minutes for initial setup

## Step-by-Step Instructions

### 1. Create an Intuit Developer Account

1. Open your browser and go to: https://developer.intuit.com

2. Click **Sign Up** in the top right corner
   - If you already have an Intuit account (from QuickBooks, TurboTax, Mint, etc.), click **Sign In** instead

3. Fill out the registration form:
   - Email address
   - Password
   - Name and phone number

4. Verify your email address if prompted

### 2. Create a New App

1. After signing in, go to: https://developer.intuit.com/app/developer/dashboard

2. Click **Create API keys**

3. You'll be taken to a Workspaces page. Under "Sample Workspace" (or any existing workspace), click the **+** button to create a new app

4. Fill in the app details:
   - **App name**: Enter something like "Migrate"
   - **App type**: Select **QuickBooks Online and Payments**
   - **Permissions**: Select **com.intuit.quickbooks.accounting** only
     - You do NOT need `com.intuit.quickbooks.payment` (that's for processing credit cards)

5. Click **Create app**

**Note:** You only need ONE app. The same credentials work for both your source and destination QBO accounts - you choose which company to connect during each authorization.

**Multiple companies under one login?** If both your source and destination QBO companies are accessible from the same Intuit login, you'll use the same credentials for both. During `auth source`, select your source company. During `auth dest`, you'll sign in again (or use an incognito window) and select your destination company.

### 3. Get Your Credentials

1. After creating the app, you'll be taken to the app dashboard

2. Click on **Keys & OAuth** in the left sidebar

3. You'll see two sections: "Development" and "Production"
   - For testing, use **Development** keys (sandbox)
   - For real migration, use **Production** keys

4. Copy these values (you'll need them later):
   - **Client ID** - A long string of letters and numbers
   - **Client Secret** - Click "Show" to reveal it, then copy

### 4. Configure Redirect URI

The redirect URI tells Intuit where to send you after authorization. The tool runs a local server to receive this callback.

1. In the **Keys & OAuth** section, find **Redirect URIs**

2. Click **Add URI**

3. Enter exactly:
   ```
   http://localhost:8585/callback
   ```

4. Click **Save**

**Important:** The URI must match exactly, including:
- `http://` (not `https://`)
- `localhost` (not `127.0.0.1`)
- Port `8585`
- Path `/callback`

### 5. Configure the Tool

1. Open your project directory in a terminal

2. If you haven't already, copy the example environment file:
   ```bash
   cp .env.example .env
   ```

3. Open `.env` in a text editor

4. Add your credentials:
   ```
   SOURCE_CLIENT_ID=ABc123yourClientIdHere
   SOURCE_CLIENT_SECRET=XyZ789yourClientSecretHere

   DEST_CLIENT_ID=ABc123yourClientIdHere
   DEST_CLIENT_SECRET=XyZ789yourClientSecretHere
   ```

   **Note:** You can use the same credentials for both source and destination. The tool connects to different QBO companies based on which account you authorize.

5. Save the file

### 6. Authorize the Source Account

1. Run the authorization command:
   ```bash
   ./bin/qbomigrate auth source
   ```

2. Your browser will open to the Intuit sign-in page

3. Sign in with the credentials for your **source** QBO account (the one you're migrating FROM)

4. Select the company you want to connect to

5. Click **Connect** to authorize the app

6. You'll see "Authorization Successful!" in your browser

7. Return to the terminal - it should confirm the connection

### 7. Authorize the Destination Account

1. Run:
   ```bash
   ./bin/qbomigrate auth dest
   ```

2. **Important:** If you're already signed into QuickBooks in your browser, you may need to:
   - Sign out of QuickBooks first, OR
   - Use a different browser or incognito/private window

3. Sign in with the credentials for your **destination** QBO account

4. Select the company and authorize

### 8. Verify Authentication

Check that both accounts are connected:

```bash
./bin/qbomigrate auth source --status
./bin/qbomigrate auth dest --status
```

You should see the Realm ID (company identifier) for each account.

## Using Sandbox Accounts for Testing

Intuit provides sandbox (test) accounts so you can test the migration without affecting real data.

### Create Sandbox Companies

1. Go to: https://developer.intuit.com/app/developer/sandbox

2. Click **Add sandbox** to create test companies

3. You can create multiple sandboxes to test migration between them

### Connect to Sandbox

When authorizing with sandbox accounts:

1. Use your **Development** keys (not Production)

2. When the Intuit sign-in page appears, click **Sign in with Sandbox credentials**

3. Use the sandbox email and password shown in your developer dashboard

## Troubleshooting

### "redirect_uri_mismatch" Error

The redirect URI in your app settings doesn't match. Verify:
- The URI is exactly `http://localhost:8585/callback`
- There are no trailing spaces
- You saved the changes in the developer portal

### Can't Connect to Different QBO Companies

The browser remembers your Intuit session. To connect to a different company:

1. Sign out of QuickBooks Online in your browser
2. Clear Intuit cookies, OR
3. Use an incognito/private browser window

### Port Already in Use

If port 8585 is busy, use a different port:

```bash
./bin/qbomigrate auth source --port=9090
```

Then add `http://localhost:9090/callback` to your app's redirect URIs.

### Production vs Development Keys

- **Development keys** work with sandbox accounts only
- **Production keys** work with real QBO accounts

Make sure you're using the right keys for your accounts.

## Security Notes

- Never share your Client Secret publicly
- The `.env` file is excluded from git via `.gitignore`
- OAuth tokens are stored locally in `data/tokens/` and are also gitignored
- Tokens expire and are automatically refreshed when needed
- You can revoke access at any time with `./bin/qbomigrate auth source --revoke`
