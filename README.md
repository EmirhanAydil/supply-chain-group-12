# Supply Chain Management System

**CMPE341 – Database Design and Management** (Atılım University, Fall 2026-2027)

**Group 12:** Nehir Yakut, Azra Kaplan, Volkan Sert, Emirhan Yiğit Aydil

A containerized web-based Supply Chain Management and ERP system developed with PHP 8.2 (Apache), PostgreSQL 16, and Bootstrap 5 (CDN).

---

## Getting Started
## Live Demo
- **AWS EC2 Deployment:** http://16.171.21.113:8080

### Prerequisites
- [Docker](https://www.docker.com/) and [Docker Compose](https://docs.docker.com/compose/)

### Running the Application

1. Clone the repository and navigate to the project directory:
   ```bash
   git clone https://github.com/EmirhanAydil/supply-chain-group-12.git
   cd supply-chain-group-12
   ```

2. Build and launch the containers:
   ```bash
   docker compose up --build -d
   ```

3. Open your browser and access the web interface:  
   **`http://localhost:8080`**

### Stopping & Resetting

- **Stop containers:**
  ```bash
  docker compose down
  ```
- **Reset database and re-run initial seed (`init.sql`):**
  ```bash
  docker compose down -v && docker compose up --build -d
  ```

---

## Test Credentials

| Role | Username / Identifier | Password | Permissions & Scope |
| :--- | :--- | :--- | :--- |
| **Admin** | `admin` | `password` | Full administrative control (CRUD operations on products/suppliers, inventory adjustments, order fulfillment approvals, audit reports) |
| **Staff** | `user` | `password` | Internal operational access (listing products, tracking warehouse inventory, creating stock requests) |
| **Customer** | `Ali Yılmaz` | `123456` | Public customer portal (browsing catalog, warehouse selection by city, placing orders, profile management). *Self-registration available via `register.php`.* |

---

## Services & Architecture

| Service | Description | Container Port | Host Port |
| :--- | :--- | :--- | :--- |
| **`web`** | PHP 8.2 Apache runtime with `pdo_pgsql` driver. Serves application code from `./src`. | `80` | `8080` |
| **`db`** | PostgreSQL 16 database initialized with schema, relations, and initial seeds via `./init.sql`. Data persists via named volume `pgdata`. | `5432` | `5433` |

*Both containers communicate within the isolated Docker bridge network `supply_net`. The web application connects to PostgreSQL using the internal host `db:5432` (Database: `supply_chain`, User: `admin`).*

---

## Project Structure

```
├── Dockerfile
├── docker-compose.yml
├── init.sql            # Schema definitions, sample data, and seeded user credentials
├── README.md
└── src/
    ├── db.php          # PDO connection, session management, and RBAC helpers
    ├── login.php       # Unified authentication handler (Username / Full Name)
    ├── logout.php      # Session termination
    ├── register.php    # Customer registration with hashed credentials
    ├── profil.php      # Customer profile & password update
    ├── index.php       # Admin dashboard & key performance indicators (KPIs)
    ├── urunler.php     # Product catalog & CRUD management
    ├── stok.php        # Multi-warehouse inventory overview (quantity_on_hand)
    ├── stok_giris.php  # Procurement & stock-in transaction handler
    ├── siparis.php     # Customer order processing & transactional stock deduction
    └── audit.php       # Operational logs and system audit trail
```

---

## Notes
- All sensitive user passwords are encrypted using `password_hash()` (BCrypt).
- Stock level tracking relies strictly on the `inventory.quantity_on_hand` relation across regional fulfillment hubs.
