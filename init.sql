-- Tüm oturumlar için yerel saat dilimi (UTC yerine)
ALTER DATABASE supply_chain SET timezone TO 'Europe/Istanbul';
SET timezone TO 'Europe/Istanbul';

CREATE TABLE warehouse (
    warehouse_id SERIAL PRIMARY KEY,
    warehouse_name VARCHAR(100) NOT NULL,
    location VARCHAR(150) NOT NULL,
    capacity INT NOT NULL CHECK (capacity > 0)
);

CREATE TABLE supplier (
    supplier_id SERIAL PRIMARY KEY,
    supplier_name VARCHAR(100) NOT NULL,
    contact_email VARCHAR(100) UNIQUE NOT NULL,
    phone_number VARCHAR(25) NOT NULL,
    address TEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Aktif' CHECK (status IN ('Aktif', 'Askıda'))
);

CREATE TABLE product (
    product_id SERIAL PRIMARY KEY,
    supplier_id INT NOT NULL REFERENCES supplier(supplier_id) ON DELETE RESTRICT,
    product_name VARCHAR(120) NOT NULL,
    sku VARCHAR(50) UNIQUE NOT NULL,
    unit_price NUMERIC(10, 2) NOT NULL CHECK (unit_price >= 0),
    is_active BOOLEAN NOT NULL DEFAULT TRUE
);

-- NOT: Orijinal şemada warehouse_id ve product_id ayrı ayrı UNIQUE idi; bu, aynı depoda
-- birden fazla ürünü engelliyor ve örnek veri INSERT'lerini hataya düşürüyordu.
-- Doğru kısıt (depo, ürün) çiftinin benzersiz olmasıdır.
CREATE TABLE inventory (
    inventory_id SERIAL PRIMARY KEY,
    warehouse_id INT NOT NULL REFERENCES warehouse(warehouse_id) ON DELETE CASCADE,
    product_id INT NOT NULL REFERENCES product(product_id) ON DELETE CASCADE,
    quantity_on_hand INT NOT NULL DEFAULT 0 CHECK (quantity_on_hand >= 0),
    last_updated_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (warehouse_id, product_id)
);

CREATE TABLE app_users (
    user_id SERIAL PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password_hash TEXT NOT NULL,
    role VARCHAR(20) NOT NULL CHECK (role IN ('admin', 'staff', 'customer'))
);

-- user_id: portala kayıt olan müşterinin giriş hesabı (kayıtsız/eski müşteriler için NULL)
-- email: zorunlu ve benzersiz (kayıt formunda istenir)
CREATE TABLE customer (
    customer_id SERIAL PRIMARY KEY,
    user_id INT UNIQUE REFERENCES app_users(user_id) ON DELETE SET NULL,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    phone_number VARCHAR(25) NOT NULL,
    shipping_address TEXT NOT NULL
);

CREATE TABLE orders (
    order_id SERIAL PRIMARY KEY,
    customer_id INT NOT NULL REFERENCES customer(customer_id) ON DELETE RESTRICT,
    warehouse_id INT NOT NULL DEFAULT 1 REFERENCES warehouse(warehouse_id) ON DELETE RESTRICT,
    order_date TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Pending: Onay Bekliyor, Approved: Onaylandı, Processing: Hazırlanıyor
    order_status VARCHAR(30) NOT NULL CHECK (order_status IN ('Pending', 'Approved', 'Processing', 'Shipped', 'Delivered', 'Cancelled')),
    total_amount NUMERIC(12, 2) NOT NULL DEFAULT 0 CHECK (total_amount >= 0)
);

CREATE TABLE order_item (
    order_item_id SERIAL PRIMARY KEY,
    order_id INT NOT NULL REFERENCES orders(order_id) ON DELETE CASCADE,
    product_id INT NOT NULL REFERENCES product(product_id) ON DELETE RESTRICT,
    warehouse_id INT REFERENCES warehouse(warehouse_id) ON DELETE SET NULL,
    quantity INT NOT NULL CHECK (quantity > 0),
    unit_price NUMERIC(10, 2) NOT NULL CHECK (unit_price >= 0)
);

CREATE TABLE shipment (
    shipment_id SERIAL PRIMARY KEY,
    order_id INT UNIQUE NOT NULL REFERENCES orders(order_id) ON DELETE CASCADE,
    tracking_number VARCHAR(60) UNIQUE NOT NULL,
    carrier VARCHAR(60) NOT NULL,
    shipment_date DATE,
    delivery_status VARCHAR(30) NOT NULL CHECK (delivery_status IN ('Preparing', 'In Transit', 'Out for Delivery', 'Delivered', 'Returned'))
);

-- Operatörlerin açtığı malzeme talepleri (onay akışı)
CREATE TABLE purchase_request (
    request_id SERIAL PRIMARY KEY,
    requested_by INT NOT NULL REFERENCES app_users(user_id) ON DELETE CASCADE,
    product_id INT NOT NULL REFERENCES product(product_id) ON DELETE RESTRICT,
    warehouse_id INT NOT NULL REFERENCES warehouse(warehouse_id) ON DELETE RESTRICT,
    quantity INT NOT NULL CHECK (quantity > 0),
    urgency VARCHAR(20) NOT NULL DEFAULT 'Normal' CHECK (urgency IN ('Normal', 'Acil')),
    status VARCHAR(30) NOT NULL DEFAULT 'Onay Bekliyor'
        CHECK (status IN ('Onay Bekliyor', 'Hazırlanıyor', 'Sevk Edildi', 'Tamamlandı', 'İptal', 'Reddedildi')),
    note TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Satın alma / stok girişi maliyet kayıtları
CREATE TABLE stock_purchase (
    purchase_id SERIAL PRIMARY KEY,
    supplier_id INT NOT NULL REFERENCES supplier(supplier_id) ON DELETE RESTRICT,
    warehouse_id INT NOT NULL REFERENCES warehouse(warehouse_id) ON DELETE RESTRICT,
    product_id INT NOT NULL REFERENCES product(product_id) ON DELETE RESTRICT,
    quantity INT NOT NULL CHECK (quantity > 0),
    unit_cost NUMERIC(10, 2) NOT NULL CHECK (unit_cost >= 0),
    created_by INT REFERENCES app_users(user_id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Denetim (audit) kaydı
CREATE TABLE audit_log (
    log_id SERIAL PRIMARY KEY,
    user_id INT,
    username VARCHAR(50),
    action VARCHAR(60) NOT NULL,
    details TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO warehouse (warehouse_name, location, capacity) VALUES
('Central Anatolia Hub', 'Ankara, Ostim', 50000),
('Marmara Logistics Center', 'Istanbul, Tuzla', 85000),
('Aegean Port Depot', 'Izmir, Alsancak', 40000),
('Mediterranean Distribution Center', 'Mersin, Free Zone', 60000);

INSERT INTO supplier (supplier_name, contact_email, phone_number, address) VALUES
('Anatolia Steel & Fasteners', 'sales@anatoliasteel.com', '+90-312-555-0101', 'Ivedik OSB 1422. Cad. No:18, Ankara'),
('Bosphorus Electronics Ltd.', 'info@bosphoruselec.com', '+90-216-555-0202', 'GOSB Teknopark No:45, Kocaeli'),
('Aegean Packaging Co.', 'orders@aegeanpack.com', '+90-232-555-0303', 'Kemalpasa OSB Mah. 12. Sok, Izmir'),
('Marmara Industrial Motors', 'contact@marmaramotors.com', '+90-212-555-0404', 'Ikitelli OSB Metal-Is San. Sit., Istanbul');

INSERT INTO product (supplier_id, product_name, sku, unit_price) VALUES
(1, 'Heavy-Duty Steel Bolt M12 (Box of 100)', 'SKU-STL-001', 450.00),
(2, 'Industrial IoT Temperature Sensor', 'SKU-ELC-102', 1250.00),
(3, 'Corrugated Export Carton (50x40x40 cm)', 'SKU-PCK-205', 35.50),
(4, '3-Phase AC Induction Motor 5kW', 'SKU-MTR-310', 8400.00),
(2, 'Programmable Logic Controller (PLC-X2)', 'SKU-ELC-108', 6200.00);

INSERT INTO inventory (warehouse_id, product_id, quantity_on_hand, last_updated_date) VALUES
(1, 1, 1200, '2026-11-20 10:15:00'),
(1, 2, 350,  '2026-11-21 14:30:00'),
(2, 4, 85,   '2026-11-22 09:00:00'),
(2, 5, 140,  '2026-11-22 16:45:00'),
(3, 3, 9500, '2026-11-23 11:20:00'),
(4, 4, 12,   '2026-11-24 08:30:00'),
(3, 5, 7,    '2026-11-24 09:10:00');

INSERT INTO customer (full_name, email, phone_number, shipping_address) VALUES
('Volkan Sert - Sert Makina A.S.', 'volkan.sert@sertmakina.com.tr', '+90-532-411-1010', 'Sincan OSB 3. Cad. No:12, Ankara'),
('Emirhan Yigit Aydil - Aydil Otomasyon Ltd.', 'emirhan@aydilotomasyon.com.tr', '+90-533-422-2020', 'Nilufer OSB Minarelicavus, Bursa'),
('Azra Kaplan - Kaplan Lojistik & Depolama', 'azra.kaplan@kaplanlojistik.com', '+90-535-433-3030', 'Bornova Sanayi Sitesi 4502 Sok, Izmir'),
('Nehir Yakut - Yakut Enerji Sistemleri', 'nehir@yakutenerji.com.tr', '+90-536-444-4040', 'Dilovasi Makina Ihtisas OSB, Kocaeli');

INSERT INTO orders (customer_id, order_date, order_status, total_amount) VALUES
(1, '2026-11-10', 'Delivered',  15200.00),
(2, '2026-11-15', 'Shipped',    20800.00),
(3, '2026-11-18', 'Processing',  7100.00),
(1, '2026-11-22', 'Pending',    12400.00);

-- Grafik için geçmiş aylara ait örnek siparişler (kalemsiz)
INSERT INTO orders (customer_id, order_date, order_status, total_amount) VALUES
(2, CURRENT_DATE - INTERVAL '40 days',  'Delivered', 9800.00),
(3, CURRENT_DATE - INTERVAL '75 days',  'Delivered', 14300.00),
(4, CURRENT_DATE - INTERVAL '105 days', 'Delivered', 22100.00),
(1, CURRENT_DATE - INTERVAL '135 days', 'Delivered', 8700.00),
(2, CURRENT_DATE - INTERVAL '160 days', 'Delivered', 17500.00);

INSERT INTO order_item (order_id, product_id, quantity, unit_price) VALUES
(1, 1, 20,  450.00),
(1, 5, 1,  6200.00),
(2, 4, 2,  8400.00),
(2, 2, 3,  1250.00),
(3, 3, 200,  35.50),
(4, 1, 10,  450.00),
(4, 2, 4,  1250.00);

INSERT INTO shipment (order_id, tracking_number, carrier, shipment_date, delivery_status) VALUES
(1, 'TRK-2026-88410', 'Yurtici Kargo Kurumsal', '2026-11-11', 'Delivered'),
(2, 'TRK-2026-88455', 'Aras Lojistik',          '2026-11-16', 'In Transit'),
(3, 'TRK-2026-88502', 'DHL Supply Chain',       '2026-11-19', 'Preparing'),
(4, 'TRK-2026-88590', 'MNG Kurumsal',           NULL,         'Preparing');

-- Test kullanıcıları (ikisinin de şifresi: password)
INSERT INTO app_users (username, password_hash, role) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin'),
('user',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'staff'),
('musteri', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'customer');

-- 'musteri' hesabını örnek müşteri #1'e bağla
UPDATE customer SET user_id = 3 WHERE customer_id = 1;

-- Örnek talepler (user_id = 2 -> 'user')
INSERT INTO purchase_request (requested_by, product_id, warehouse_id, quantity, urgency, status, note) VALUES
(2, 1, 1, 200,  'Normal', 'Onay Bekliyor', 'Aylık bolt ikmali'),
(2, 4, 2, 5,    'Acil',   'Onay Bekliyor', 'Hat arızası için motor'),
(2, 3, 4, 1000, 'Normal', 'Hazırlanıyor',  NULL),
(2, 2, 1, 50,   'Acil',   'Sevk Edildi',   'Sensör yenileme'),
(2, 5, 2, 10,   'Normal', 'Tamamlandı',    NULL);

INSERT INTO audit_log (user_id, username, action, details) VALUES
(1, 'admin', 'Sistem', 'Örnek veriler yüklendi');
