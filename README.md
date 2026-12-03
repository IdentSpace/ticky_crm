# Ticky CRM

[![CI](https://github.com/IdentSpace/ticky_crm/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/IdentSpace/ticky_crm/actions/workflows/ci.yml)
[![Latest release](https://img.shields.io/github/v/release/IdentSpace/ticky_crm)](https://github.com/IdentSpace/ticky_crm/releases/latest)
[![Nextcloud 33–35](https://img.shields.io/badge/Nextcloud-33%E2%80%9335-0082C9?logo=nextcloud&logoColor=white)](appinfo/info.xml)
[![License AGPL-3.0](https://img.shields.io/badge/License-AGPL--3.0-blue)](LICENSE)

Release preparation and publishing: [Console release workflow](docs/releases.md).

Ticky CRM is an open-source CRM app for **Nextcloud**. Manage customers, products, and projects, organize follow-ups, and track working hours.

[License](LICENSE)  
[Changelog](CHANGELOG.md)

---

## ✨ Features

- **Client Management:** CRUD operations for clients with differentiation between companies and individuals.
- **Contacts and Address book:** Central address book for clients and contacts with full integration with Nextcloud.
- **Master Data:** Dedicated fields for contact info, billing details, VAT IDs, and commercial registration.
- **Interaction Timeline:** Chronological logging for notes, calls, and meetings with inline editing.
- **User Mentions:** Mentions (`@`) in notes using Nextcloud autocomplete and visual badges.
- **Follow-ups:** Flag customers who need attention using configurable intervals and manual overrides.
- **Products and projects:** Maintain a product catalog, assign products to customers, and link each project to multiple customers.
- **Time tracking:** Record attendance, activities, and breaks manually or with a timer. Filter by date, customer, project, or person, and print the filtered list with its total duration.
- **Finalized entries:** Edit or delete your own open entries. Finalizing an entry protects its last saved version from further edits and deletion.
- **Time entry transfers:** Send time entries to another Ticky CRM instance using export rules. Administrators can review unresolved imports and adjust the customer and project assignments of imported entries.
- **Access Control:** Settings to restrict app access to specific Nextcloud groups or users.
- **Security Middleware:** Backend validation blocking unauthorized API requests and views.
- **Localization:** Full English (`en`) and German (`de`) support including pluralization rules.
- **Nextcloud UI:** Built with official Vue components.

## Public time tracking

Open **Ticky CRM → Settings → Time Tracking** to find the full portal URL. Its app path is `/apps/ticky_crm/zeiterfassung`.

1. Enter the email address from your active Nextcloud account. The address must be assigned to exactly one account, and the Nextcloud instance must have outgoing email configured.
2. Enter the one-time code in the same browser within 30 minutes.
3. Choose **Record time** to enter a date and start and end times. Ticky CRM calculates the duration and saves the entry to your account. Choose **View my hours** to see your own entries and total for a selected date range.

Recording time in the portal uses a manual form. Customer and project selection is available to accounts with Ticky CRM access.

---

## 🚀 Roadmap &amp; Milestones

- ✅ **Customer Management**
- ✅ **Customer Notes**
- ✅ **Contacts Integration**
- ✅ **Address book for CRM**
- 🔄 **Relations between customers**
- ✅ **Products**
- ✅ **Time Tracking**
- 🔄 **File Integration**
- ⏳ **Expanded Roles and Permissions**
- ⏳ **Helpdesk**
- ⏳ **Quotes/Offers**

---

## 📋 Requirements

- **Nextcloud:** v33.x to v35.x
- **PHP:** v8.2 to v8.4
- **Database:** MariaDB/MySQL or PostgreSQL (supported by Nextcloud Core)

---

⚖️ License  
This project is licensed under the GNU Affero General Public License v3.0 (AGPL-3.0) - see the LICENSE file for details.

👤 Author  
Developed and maintained with ❤️ by IdentSpace.
