CREATE DATABASE IF NOT EXISTS ABC_DB CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE ABC_DB;

-- SET FOREIGN_KEY_CHECKS=0;

-- User Types Table 
CREATE TABLE UserTypes (
    UserTypeID INT AUTO_INCREMENT PRIMARY KEY,
    TypeName VARCHAR(50) NOT NULL UNIQUE COMMENT 'Name of the user type (e.g., Admin, Customer)',
    Description TEXT NULL COMMENT 'Optional description of the user type/role'
) ENGINE=InnoDB COMMENT='Defines different types/roles for users';

-- Users Table 
CREATE TABLE Users (
    UserID INT AUTO_INCREMENT PRIMARY KEY NOT NULL,
    UserTypeID INT NOT NULL COMMENT 'FK to UserTypes table, defines the role',
    Username VARCHAR(50) UNIQUE NOT NULL COMMENT 'Unique username for login',
    Email VARCHAR(100) UNIQUE NOT NULL COMMENT 'Unique email address',
    Password_hash VARCHAR(255) NOT NULL COMMENT 'Securely hashed password',
    First_name VARCHAR(50) NULL COMMENT 'First name (nullable for system/non-customer accounts)',
    Last_name VARCHAR(50) NULL COMMENT 'Last name (nullable for system/non-customer accounts)',
    Contact_number VARCHAR(20) UNIQUE NULL COMMENT 'Contact number (nullable, unique if provided)',
    Date_of_birth DATE NULL COMMENT 'Date of birth (nullable)',
    Profile_Picture VARCHAR(255) NULL DEFAULT NULL COMMENT 'Path or URL to profile picture',
    IsActive BOOLEAN DEFAULT TRUE COMMENT 'Allows deactivating accounts without deleting',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (UserTypeID) REFERENCES UserTypes(UserTypeID) ON DELETE RESTRICT -- Prevent deleting a type if users have it
) ENGINE=InnoDB COMMENT='Stores all user accounts (customers, admins, etc.)';


-- Address Table 
CREATE TABLE AddressTable (
    Address_ID INT AUTO_INCREMENT PRIMARY KEY NOT NULL,
    UserID INT NOT NULL COMMENT 'FK to the new Users table',
    Street_Address VARCHAR(150) NOT NULL,
    Barangay VARCHAR(50) NOT NULL,
    City VARCHAR(50) NOT NULL,
    Province VARCHAR(50) NOT NULL,
    Zip_code VARCHAR(10) NOT NULL,
    Is_Default BOOLEAN DEFAULT FALSE,
    Address_Type VARCHAR(20) NULL,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE -- If user is deleted, delete their addresses
) ENGINE=InnoDB COMMENT='Stores shipping/billing addresses for users';



CREATE TABLE CategoryTable (
    Category_ID INT AUTO_INCREMENT PRIMARY KEY NOT NULL,
    Category_name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB COMMENT='Stores product categories';

CREATE TABLE ProductTable (
    Product_ID VARCHAR(10) PRIMARY KEY NOT NULL,
    Category_ID INT NOT NULL,
    Product_name VARCHAR(100) NOT NULL,
    Price DECIMAL(10, 2) NOT NULL,
    StockQuantity INT NOT NULL DEFAULT 5,
    IsActive BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (Category_ID) REFERENCES CategoryTable(Category_ID) ON DELETE RESTRICT
) ENGINE=InnoDB COMMENT='Stores core product information';

CREATE TABLE ProductDescriptions (
    Description_ID INT AUTO_INCREMENT PRIMARY KEY NOT NULL,
    Product_ID VARCHAR(10) NOT NULL UNIQUE,
    Dimension VARCHAR(200) NULL,
    Features TEXT NOT NULL,
    FOREIGN KEY (Product_ID) REFERENCES ProductTable(Product_ID) ON DELETE CASCADE
) ENGINE=InnoDB COMMENT='Stores detailed descriptions for products';

CREATE TABLE ProductImages (
    Image_ID INT AUTO_INCREMENT PRIMARY KEY NOT NULL,
    Product_ID VARCHAR(10) NOT NULL COMMENT 'FK to ProductTable (Matches ProductTable PK type/length)',
    Image_URL VARCHAR(255) NOT NULL COMMENT 'Path or URL to the image file',
    Alt_Text VARCHAR(100) NULL COMMENT 'Descriptive text for accessibility/SEO',
    Display_Order INT DEFAULT 0 COMMENT 'Optional: control image display sequence',
    Is_Primary BOOLEAN DEFAULT FALSE COMMENT 'Optional: Mark one image as the main/thumbnail image',
    FOREIGN KEY (Product_ID) REFERENCES ProductTable(Product_ID) ON DELETE CASCADE
) ENGINE=InnoDB COMMENT='Stores multiple images per product (Normalized)';



-- Cart Table 
CREATE TABLE CartTable (
    Cart_ID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL COMMENT 'FK linking to the new Users table',
    Product_ID VARCHAR(10) NOT NULL,
    Quantity INT NOT NULL DEFAULT 1,
    Added_Date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_product (UserID, Product_ID),
    FOREIGN KEY (UserID) REFERENCES Users (UserID) ON DELETE CASCADE, -- If user deleted, clear cart
    FOREIGN KEY (Product_ID) REFERENCES ProductTable (Product_ID) ON DELETE CASCADE,
    CHECK (Quantity > 0)
) ENGINE=InnoDB COMMENT='Shopping Cart Items';

-- Orders Table 
CREATE TABLE Orders (
    OrderID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL COMMENT 'FK linking to the new Users table',
    OrderDate DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    TotalAmount DECIMAL(12, 2) NOT NULL,
    ShippingAddress_ID INT NULL,
    BillingAddress_ID INT NULL,
    ShipName VARCHAR(100) NOT NULL,
    ShipStreetAddress VARCHAR(150) NOT NULL,
    ShipBarangay VARCHAR(50) NOT NULL,
    ShipCity VARCHAR(50) NOT NULL,
    ShipProvince VARCHAR(50) NOT NULL,
    ShipZipCode VARCHAR(10) NOT NULL,
    OrderStatus VARCHAR(50) NOT NULL DEFAULT 'Pending',
    PaymentMethod VARCHAR(50) NULL,
    PaymentStatus VARCHAR(50) DEFAULT 'Pending',
    TransactionID VARCHAR(100) NULL,
    Notes TEXT NULL,
    FOREIGN KEY (UserID) REFERENCES Users (UserID) ON DELETE RESTRICT, -- Prevent deleting user with orders
    FOREIGN KEY (ShippingAddress_ID) REFERENCES AddressTable (Address_ID) ON DELETE SET NULL,
    FOREIGN KEY (BillingAddress_ID) REFERENCES AddressTable (Address_ID) ON DELETE SET NULL
) ENGINE=InnoDB COMMENT='Stores main order header information';

-- OrderItems Table 
CREATE TABLE OrderItems (
    OrderItemID INT AUTO_INCREMENT PRIMARY KEY,
    OrderID INT NOT NULL,
    ProductID VARCHAR(10) NOT NULL,
    Quantity INT NOT NULL,
    PricePerItem DECIMAL(10, 2) NOT NULL,
    LineTotal DECIMAL(12, 2) GENERATED ALWAYS AS (Quantity * PricePerItem) STORED,
    FOREIGN KEY (OrderID) REFERENCES Orders (OrderID) ON DELETE CASCADE,
    FOREIGN KEY (ProductID) REFERENCES ProductTable (Product_ID) ON DELETE RESTRICT,
    CHECK (Quantity > 0)
) ENGINE=InnoDB COMMENT='Stores individual items within each order';


CREATE TABLE Suppliers (
    SupplierID INT AUTO_INCREMENT PRIMARY KEY,
    SupplierName VARCHAR(100) NOT NULL UNIQUE,
    ContactPerson VARCHAR(100) NULL,
    Email VARCHAR(100) NULL UNIQUE,
    Phone VARCHAR(50) NULL,
    Address TEXT NULL,
    IsActive BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB COMMENT='Stores information about product suppliers';

-- Purchase Orders Table
CREATE TABLE PurchaseOrders (
    PurchaseOrderID INT AUTO_INCREMENT PRIMARY KEY,
    SupplierID INT NOT NULL,
    PerformedByUserID INT NULL COMMENT 'FK to Users table (must be an Admin type user), who placed/managed PO',
    OrderDate DATETIME DEFAULT CURRENT_TIMESTAMP,
    ExpectedDeliveryDate DATE NULL,
    Status VARCHAR(50) DEFAULT 'Pending',
    TotalCost DECIMAL(12, 2) NULL DEFAULT 0.00,
    Notes TEXT NULL,
    FOREIGN KEY (SupplierID) REFERENCES Suppliers(SupplierID) ON DELETE RESTRICT,
    FOREIGN KEY (PerformedByUserID) REFERENCES Users(UserID) ON DELETE SET NULL -- Keep PO if user deleted, but lose link
) ENGINE=InnoDB COMMENT='Header information for purchase orders placed with suppliers';

-- PurchaseOrderItems Table
CREATE TABLE PurchaseOrderItems (
    POItemID INT AUTO_INCREMENT PRIMARY KEY,
    PurchaseOrderID INT NOT NULL,
    ProductID VARCHAR(10) NOT NULL,
    QuantityOrdered INT NOT NULL,
    CostPerItem DECIMAL(10, 2) NOT NULL,
    QuantityReceived INT NULL DEFAULT 0,
    LineCost DECIMAL(12, 2) GENERATED ALWAYS AS (QuantityOrdered * CostPerItem) STORED,
    FOREIGN KEY (PurchaseOrderID) REFERENCES PurchaseOrders(PurchaseOrderID) ON DELETE CASCADE,
    FOREIGN KEY (ProductID) REFERENCES ProductTable(Product_ID) ON DELETE RESTRICT,
    CHECK (QuantityOrdered > 0)
) ENGINE=InnoDB COMMENT='Line items for each purchase order';


-- Contact Messages Table 
CREATE TABLE ContactMessages (
    MessageID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NULL COMMENT 'FK to Users table (if submitted by logged-in user)',
    SenderName VARCHAR(100) NOT NULL,
    SenderEmail VARCHAR(100) NOT NULL,
    Subject VARCHAR(255) NOT NULL,
    Message TEXT NOT NULL,
    SubmittedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Status VARCHAR(50) NOT NULL DEFAULT 'New',
    AdminNotes TEXT NULL,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE SET NULL -- Keep message if user deleted
) ENGINE=InnoDB COMMENT='Stores messages sent via contact form';

-- Admin Activity Log Table 
CREATE TABLE AdminActivityLog (
    LogID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NULL COMMENT 'FK to Users table (user performing action, typically Admin type), NULL if system/user deleted',
    ActionType VARCHAR(100) NOT NULL,
    RelatedRecordID VARCHAR(255) NULL,
    RecordType VARCHAR(50) NULL,
    Description TEXT NULL,
    Timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    IP_Address VARCHAR(45) NULL,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE SET NULL -- Keep log if user deleted
) ENGINE=InnoDB COMMENT='Tracks actions performed by users (typically Admins)';


-- Re-enable foreign key checks
-- SET FOREIGN_KEY_CHECKS=1;
