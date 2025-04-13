CREATE DATABASE ABC_DB;
USE ABC_DB;

-- Admin Table
CREATE TABLE AdminTable (
    Admin_ID INT(2) PRIMARY KEY NOT NULL,
    Admin_username VARCHAR(20) NOT NULL,
    Admin_email VARCHAR(30) NOT NULL,
    Admin_password VARCHAR(30) NOT NULL
);

-- User Table
CREATE TABLE UserTable (
    User_ID INT(5) PRIMARY KEY NOT NULL,
    First_name VARCHAR(30) NOT NULL,
    Last_name VARCHAR(30) NOT NULL,
    Email VARCHAR(30) NOT NULL,
    Password VARCHAR(30) NOT NULL,
    Username VARCHAR(30) NOT NULL,
    Contact_number BIGINT(11) NOT NULL,
    Date_of_birth DATE NOT NULL
);

-- Address Table
CREATE TABLE AddressTable (
    Address_ID INT(5) PRIMARY KEY NOT NULL,
    User_ID INT(5) NOT NULL,
    Street_Address VARCHAR(55) NOT NULL,
    Barangay VARCHAR(30) NOT NULL,
    City VARCHAR(30) NOT NULL,
    Province VARCHAR(55) NOT NULL,
    Zip_code INT(5) NOT NULL,
    FOREIGN KEY (User_ID) REFERENCES UserTable(User_ID)
);

-- Category Table
CREATE TABLE CategoryTable (
    Category_ID INT(4) PRIMARY KEY NOT NULL,
    Category_name VARCHAR(30) NOT NULL
);

-- Product Table
CREATE TABLE ProductTable (
    Product_ID VARCHAR(8) PRIMARY KEY NOT NULL,
    Category_ID INT(4) NOT NULL,
    Product_name VARCHAR(80) NOT NULL,
    Price INT NOT NULL,
    FOREIGN KEY (Category_ID) REFERENCES CategoryTable(Category_ID)
);

-- Supplier Table
CREATE TABLE SupplierTable (
    Supplier_ID INT(5) PRIMARY KEY NOT NULL,
    Supplier_name VARCHAR(30) NOT NULL
);

-- Supplier_Product Table (Many-to-Many relationship between Supplier and Product)
CREATE TABLE Supplier_ProductTable (
    Supplier_ID INT(5) NOT NULL,
    Product_ID VARCHAR(6) NOT NULL,
    PRIMARY KEY (Supplier_ID, Product_ID),
    FOREIGN KEY (Supplier_ID) REFERENCES SupplierTable(Supplier_ID),
    FOREIGN KEY (Product_ID) REFERENCES ProductTable(Product_ID)
);

-- Order Table
CREATE TABLE OrderTable (
    Order_ID INT(5) PRIMARY KEY NOT NULL,
    User_ID INT(5) NOT NULL,
    Product_ID VARCHAR(6) NOT NULL,
    Quantity INT(2) NOT NULL,
    FOREIGN KEY (User_ID) REFERENCES UserTable(User_ID),
    FOREIGN KEY (Product_ID) REFERENCES ProductTable(Product_ID)
);

-- Purchasing Table
CREATE TABLE PurchasingTable (
    Purchase_ID INT(5) PRIMARY KEY NOT NULL,
    Product_ID VARCHAR(6) NOT NULL,
    Order_ID INT(5) NOT NULL,
    Admin_ID INT(2) NOT NULL,
    FOREIGN KEY (Product_ID) REFERENCES ProductTable(Product_ID),
    FOREIGN KEY (Order_ID) REFERENCES OrderTable(Order_ID),
    FOREIGN KEY (Admin_ID) REFERENCES AdminTable(Admin_ID)
);

-- Payment Table
CREATE TABLE PaymentTable (
    Payment_ID INT(5) PRIMARY KEY NOT NULL,
    Order_ID INT(5) NOT NULL,
    User_ID INT(5) NOT NULL, -- Added User_ID
    Total_Price INT(6) NOT NULL,
    Payment_Method VARCHAR(50) NOT NULL,
    FOREIGN KEY (Order_ID) REFERENCES OrderTable(Order_ID),
    FOREIGN KEY (User_ID) REFERENCES UserTable(User_ID)
);

-- Picture Table
CREATE TABLE ImageTable (
	Image_ID INT(8) PRIMARY KEY NOT NULL,
    Product_ID VARCHAR(8) NOT NULL,
    Img_1 VARCHAR(15) NOT NULL,
    Img_2 VARCHAR(15) NOT NULL,
    Img_3 VARCHAR(15),
    Img_4 VARCHAR(15),
    FOREIGN KEY (Product_ID) REFERENCES ProductTable(Product_ID)
);	


INSERT INTO CategoryTable VALUES

(1, 'Action Cameras'),
(2, 'Digital Cameras'),
(3, 'Film Cameras'),
(4, 'Professional Cameras'),
(5, 'Studio and Broadcast Cameras'),
(6, 'Accessories');


INSERT INTO ProductTable (Product_ID, Category_ID, Product_name, Price) VALUES

-- Action Cameras / Page 1
('A101', 1, 'Insta360 X3 Pocket 360 Action Camera', 24990),
('A102', 1, 'GoPro Max 360', 27990),
('A103', 1, 'Ricoh THETA X 360 Degree Spherical Camera', 42990),

('A201', 1, 'Insta360 Ace Pro 2', 28990),
('A202', 1, 'DJI OSMO Action 5 Pro', 25990),
('A203', 1, 'DJI OSMO Pocket 3', 34990),
('A204', 1, 'GoPro HERO 13 Black', 28990),

('A301', 1, 'Autel Robotics Evo Lite+', 75990),
('A302', 1, 'DJI Air 3', 56990),
('A303', 1, 'DJI Mini 4 Pro', 45990),
('A304', 1, 'DJI Avata 2', 57990),
('A305', 1, 'DJI Mavic 3 Pro', 87990),

-- Digital Cameras / Page 2
('D101', 2, 'Canon PowerShot V1', 30990),
('D102', 2, 'Fujifilm X100VI', 67990),
('D103', 2, 'Fujifilm X-T50', 57990),
('D104', 2, 'Leica Q3', 299990),
('D105', 2, 'Ricoh GR IIIx', 49990),
('D106', 2, 'Sony Cyber-shot DSC-RX100 VII', 64990),
('D107', 2, 'Sony ZV-1F', 34990),

('D201', 2, 'Fujifilm FinePix XP140', 11990),
('D202', 2, 'Leica X-U (Typ 113)', 159990),
('D203', 2, 'Nikon Coolpix W300', 18990),
('D204', 2, 'OM System Tough TG-7', 22990),
('D205', 2, 'Panasonic Lumix TS7/ FT7', 19990),

-- Film Cameras / Page 3
('F101', 3, 'Fujifilm QuickSnap Flash 400', 799),
('F102', 3, 'Ilford HP5 Plus Single Use Camera', 999),
('F103', 3, 'Kodak FunSaver 35mm Single Use Camera', 899),

('F201', 3, 'AgfaPhoto LeBox 400 Flash Camera', 699),
('F202', 3, 'Lomography Simple Use Reloadable Camera', 1590),

('F301', 3, 'Mini Evo', 7990),
('F302', 3, 'Mini LiPlay', 6990),
('F303', 3, 'Polaroid Now+', 6990),
('F304', 3, 'Polaroid Originals OneStep 2 VF', 5990),
('F305', 3, 'Polaroid Snap', 6490),

-- Professional Cameras / Page 4
('PR101', 4, 'Canon EOS R6', 159990),
('PR102', 4, 'Fujifilm X-T4', 89990),
('PR103', 4, 'Nikon Z6 II', 114990),
('PR104', 4, 'Olympus OM-D E-M1 Mark III', 99990),
('PR105', 4, 'Panasonic Lumix GH5', 79990),
('PR106', 4, 'Sony Alpha a7 III', 99990),

('PR201', 4, 'Canon EOS 5D Mark IV', 139990),
('PR203', 4, 'Canon EOS-1D X Mark III', 349990),
('PR205', 4, 'Nikon D850', 149990),

('PR301', 4, 'Canon PowerShot G3 X', 59990),
('PR302', 4, 'Nikon Coolpix P1000', 49990),
('PR303', 4, 'Panasonic Lumix FZ1000 II', 39990),

('PR401', 4, 'Fujifilm GFX 100S', 349990),
('PR402', 4, 'Fujifilm GFX50S', 249990),
('PR403', 4, 'Hasselblad 907X 50C', 599990),
('PR404', 4, 'Hasselblad X1D II 50C', 499990),
('PR405', 4, 'Pentax 645Z', 299990),
('PR406', 4, 'Phase One XF IQ4', 799990),

-- Studio and Broadcast / Page 5
('S101', 5, 'Arri Alexa LF', 8000000), 
('S102', 5, 'Blackmagic URSA Broadcast', 168000), 
('S103', 5, 'Canon XF705', 308000), 
('S104', 5, 'Panasonic AJ-PX5000G', 392000), 
('S105', 5, 'RED Komodo 6K', 364000), 
('S106', 5, 'Sony FX6', 308000), 
('S107', 5, 'Sony PXW-FX9', 336000), 
('S108', 5, 'Sony VENICE', 1960000), 

('S201', 5, 'ARRI AMIRA', 2352000), 
('S202', 5, 'Blackmagic URSA Mini Pro 12K', 336000), 
('S203', 5, 'Grass Valley LDX 86N', 1232000), 
('S204', 5, 'Panasonic AK-HC5000', 728000), 
('S205', 5, 'RED DSMC2 HELIUM 8K S35', 1008000), 

-- Accessories / Page 6  
-- Bags
('AC101', 6, 'Lowepro ProTactic 450 AW II', 10080), 
('AC102', 6, 'Nomatic Camera Bag', 8400), 
('AC103', 6, 'Ona The Bowery', 7200), 
    
-- Batteries
('AC201', 6, 'Canon LP-E6N', 2240), 
('AC202', 6, 'Fujifilm NP-W126S', 1120), 
('AC203', 6, 'GoPro Hero 9/10/11 Batteries (Enduro)', 1120), 

-- Battery Chargers
('AC301', 6, 'Anker PowerPort ATOM PD 2', 2240), 
('AC302', 6, 'Nikon MH-25a', 1120), 
('AC303', 6, 'Canon LC-E6E', 1120), 

-- Battery Grips
('AC401', 6, 'Canon BG-E20 Battery Grip', 8400), 
('AC402', 6, 'Fujifilm VPB-XT2 Vertical Power Booster Grip', 8400), 
('AC403', 6, 'Godox PB960 Power Pack', 9600), 

-- Flash Extenders
('AC501', 6, 'Fotodiox Pro Softbox for Speedlite', 3360), 
('AC502', 6, 'Lume Cube 2.0 Flash Extension', 3600), 
('AC503', 6, 'MagMod MagBounce', 2240), 
	
-- Films
('AC601', 6, 'Fujifilm Velvia 50', 1600),  
('AC602', 6, 'Impossible Project PX 680 Color Film', 2240), 
('AC603', 6, 'Kodak Portra 400', 1600), 
('AC604', 6, 'Polaroid Originals 600 Film', 1440), 

-- Lenses
('AC701', 6, 'Canon RF 85mm f/1.2L USM', 224000), 
('AC702', 6, 'Nikon AF-S Nikkor 70-200mm f/2.8E FL ED VR', 224000), 
('AC703', 6, 'Sony FE 70-200mm f/2.8 GM OSS', 224000), 

-- Microphones
('AC801', 6, 'Deity V-Mic D3 Pro', 8400), 
('AC802', 6, 'Rode Wireless GO II', 16800), 
('AC803', 6, 'Sennheiser EW 112P G4 Wireless Lavalier Microphone System', 32000), 

-- Straps    
('AC901', 6, 'Cotton Carrier Camera Harness', 7200), 
('AC902', 6, 'Hard Graft Camera Strap', 8400), 
('AC903', 6, 'HoldFast Gear MoneyMaker Dual Camera Strap', 16800), 

-- Stabilizers     
('AC1001', 6, 'Edelkrone Focus One V2 & Camera Stabilizer', 84000), 
('AC1002', 6, 'FeiyuTech AK2000C', 28000), 
 
-- Storage
('AC1101', 6, 'AC1001, CFExpress Type B (ProGrade Digital, SanDisk Extreme)', 16800), 
('AC1102', 6, 'Lexar Professional 2000x SD UHS-II', 9600), 
('AC1103', 6, 'Sony SF-G Tough Series SD UHS-II', 14400), 

-- Tripods    
('AC1201', 6, 'Benro S6 Video Tripod Kit', 28000), 
('AC1202', 6, 'Gitzo GT1545T Series 1 Traveler', 56000), 
('AC1203', 6, 'Joby GorillaPod Video Pro 5K', 10080);

SELECT COUNT(*) AS TotalProducts
FROM ProductTable;

SELECT * FROM ProductTable;

DROP TABLE ProductTable;
DROP DATABASE ABC_DB;
