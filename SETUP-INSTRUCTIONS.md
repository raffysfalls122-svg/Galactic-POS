# Galactic POS System - Setup Instructions

## Step 1: Extract Files
1. Extract all files to: `C:\xampp\htdocs\Galactic_POS_System\`
2. Make sure all folders are present: admin/, cashier/, includes/, assets/, scripts/

## Step 2: Create Database
1. Open phpMyAdmin: http://localhost/phpmyadmin
2. Click "New" to create a new database
3. Name it: `pos_system`
4. Click "Create"

## Step 3: Import Database Tables
1. Select the `pos_system` database
2. Click "Import" tab
3. Click "Choose File"
4. Navigate to: `scripts/database-setup.sql`
5. Click "Go" to import

## Step 4: Create User Accounts
Run this script in your browser to create admin and cashier accounts:
http://localhost/Galactic_POS_System/scripts/create-users.php

This will create:
- Admin Account: username: `admin`, password: `admin123`
- Cashier Account: username: `cashier`, password: `cashier123`

## Step 5: Access the System
Open: http://localhost/Galactic_POS_System/

### Admin Login
- Username: `admin`
- Password: `admin123`
- Access: Full system access including product management, inventory, reports, and user management

### Cashier Login
- Username: `cashier`
- Password: `cashier123`
- Access: POS system, transaction viewing, and receipt printing

## Troubleshooting

### Can't login?
1. Make sure you ran the create-users.php script
2. Check that the database name in config.php matches your database
3. Verify XAMPP MySQL is running

### Database connection error?
1. Check config.php has correct database credentials
2. Default is: host=localhost, user=root, password=(empty), database=pos_system
3. Make sure XAMPP MySQL service is running

### Page not found?
1. Verify all files are in htdocs/Galactic_POS_System/
2. Check that XAMPP Apache is running
3. Access via: http://localhost/Galactic_POS_System/ (not just http://localhost/)
