-- Add image_url column to products table
ALTER TABLE products ADD COLUMN IF NOT EXISTS image_url VARCHAR(500) NULL AFTER description;

-- Update products with placeholder images based on product type
-- Electronics
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1527864550417-7fd91fc51a46?w=200&h=200&fit=crop' WHERE barcode = '8901234567890'; -- Wireless Mouse
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1587829741301-dc798b83add3?w=200&h=200&fit=crop' WHERE barcode = '8901234567891'; -- USB Keyboard
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1558618666-fcd25c85cd64?w=200&h=200&fit=crop' WHERE barcode = '8901234567895'; -- HDMI Cable
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1597872200969-2b65d56bd16b?w=200&h=200&fit=crop' WHERE barcode = '8901234567896'; -- USB Flash Drive
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1590658268037-6bf12165a8df?w=200&h=200&fit=crop' WHERE barcode = '8901234567897'; -- Bluetooth Earbuds
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1583394838336-acd977736f90?w=200&h=200&fit=crop' WHERE barcode = '8901234567908'; -- Phone Charger
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1588872657578-7efd1f1555ed?w=200&h=200&fit=crop' WHERE barcode = '8901234567909'; -- Screen Protector

-- Food & Beverages
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1548839140-29a749e1cf4d?w=200&h=200&fit=crop' WHERE barcode = '8901234567892'; -- Bottled Water
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1559056199-641a0ac8b55e?w=200&h=200&fit=crop' WHERE barcode = '8901234567893'; -- Coffee Beans
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1612929633738-8fe44f7ec841?w=200&h=200&fit=crop' WHERE barcode = '8901234567898'; -- Instant Noodles
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1548907040-4baa42d10919?w=200&h=200&fit=crop' WHERE barcode = '8901234567899'; -- Chocolate Bar
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1622543925917-763c34d1a86e?w=200&h=200&fit=crop' WHERE barcode = '8901234567900'; -- Energy Drink
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1566478989037-eec170784d0b?w=200&h=200&fit=crop' WHERE barcode = '8901234567901'; -- Potato Chips

-- Clothing
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?w=200&h=200&fit=crop' WHERE barcode = '8901234567894'; -- T-Shirt
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1542272604-787c3835535d?w=200&h=200&fit=crop' WHERE barcode = '8901234567902'; -- Jeans
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1625910513413-5fc45b7e02f0?w=200&h=200&fit=crop' WHERE barcode = '8901234567903'; -- Polo Shirt
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1588850561407-ed78c282e89b?w=200&h=200&fit=crop' WHERE barcode = '8901234567904'; -- Cap

-- Home & Garden
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1416879595882-3373a0480b5b?w=200&h=200&fit=crop' WHERE barcode = '8901234567905'; -- Garden Hose
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1485955900006-10f4d324d411?w=200&h=200&fit=crop' WHERE barcode = '8901234567906'; -- Plant Pot
UPDATE products SET image_url = 'https://images.unsplash.com/photo-1565814329452-e1efa11c5b89?w=200&h=200&fit=crop' WHERE barcode = '8901234567907'; -- LED Bulb

-- Set default image for any products without images
UPDATE products SET image_url = 'https://via.placeholder.com/200x200/6c757d/ffffff?text=No+Image' WHERE image_url IS NULL OR image_url = '';
