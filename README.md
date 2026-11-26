# JT Billing

A small WordPress plugin for freelancers in Germany: write invoices and contracts in the dashboard, get a clean PDF, and have it filed in Google Drive automatically.

## What it does

- **Invoices** with 19 % VAT or reverse charge (§ 13b UStG), consecutive invoice numbers and payment status.
- **Contracts** built from sections, with signature lines for both sides. Text supports `**bold**` and `- ` bullet lists.
- **Customers** are saved once (name, address, VAT ID) and picked from a dropdown in every form.
- **PDFs** are rendered on your own server with Dompdf, using your sender data, logo or wordmark and an optional signature image.
- **Google Drive** (optional): each PDF is uploaded into a folder per year and type. You connect your own Google Cloud OAuth client, so no data passes through a third party.

Everything you enter (sender data, bank details, tax numbers, Google credentials) is stored in your WordPress database only. The plugin ships without any of it.

## Installation

1. Download this repository as a ZIP (Code → Download ZIP) or clone it into `wp-content/plugins/`.
2. Activate **JT Billing** under **Plugins**.
3. Open **JT Billing → Settings** and enter your sender data, bank details and, if you want Drive storage, your Google Client ID and secret (the settings page explains the steps).

Requirements: PHP 7.4+ with the `mbstring`, `dom` and `gd` extensions.

## Bundled

- [Dompdf](https://github.com/dompdf/dompdf) (LGPL-2.1) in `lib/dompdf`
- [Barlow](https://github.com/jpt/barlow) font (SIL Open Font License) in `assets/fonts`

## License

GPL-2.0-or-later, see [LICENSE](LICENSE). Made by [Jacob Tobies](https://jacobtobies.de), web developer in Nürnberg.
