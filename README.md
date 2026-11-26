# RentEase — House & Property Rental Management System (DBMS)

A complete PHP & MySQL/MariaDB Rental Management System with role-based access control (`admin`, `owner`, `tenant`), full CRUD operations across all 6 relational tables, automatic property availability synchronization, search/filtering, and a responsive dashboard UI.

## Setup Instructions (XAMPP / Localhost)

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Open **phpMyAdmin** (`http://localhost/phpmyadmin`) and import [`database.sql`](database.sql) (this creates the `rent_db` database, all 6 tables, and sample demo data).
3. Place this folder inside `htdocs` (or configure an Apache Alias/VirtualHost) and open it in your browser, e.g.:
   `http://localhost/Rental/`

## Demo Login Accounts

All demo accounts share the password **`123456`**:

| Role | Email | Capabilities |
| :--- | :--- | :--- |
| **Admin** | `admin@rentease.com` | Full access to Users, Properties, Rentals, Payments, Maintenance, and Reviews |
| **Owner** | `rahim@rentease.com` | Manage own properties, assign rentals, track rent payments, update maintenance status |
| **Tenant** | `nusrat@rentease.com` | Browse properties, view leases & payments, submit maintenance requests, write reviews |

## Database Tables (`rent_db`)

1. `Users` (`user_id`, `name`, `email`, `phone`, `role`, `password`)
2. `Properties` (`property_id`, `owner_id`, `title`, `address`, `rent`, `status`)
3. `Rentals` (`rental_id`, `property_id`, `tenant_id`, `start_date`, `end_date`, `rent_amount`, `status`)
4. `Payments` (`payment_id`, `rental_id`, `amount`, `payment_date`, `method`)
5. `MaintenanceRequests` (`request_id`, `rental_id`, `description`, `request_date`, `status`)
6. `Reviews` (`review_id`, `property_id`, `tenant_id`, `rating`, `comment`, `review_date`)
