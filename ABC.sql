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
('PR202', 4, 'Canon EOS-1D X Mark III', 349990),
('PR203', 4, 'Nikon D850', 149990),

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

INSERT INTO ImageTable (Image_ID, Product_ID, Img_1, Img_2, Img_3, Img_4) VALUES

(1, 'A101', 'A101_1.jpg', 'A101_2.jpg', 'A101_3.jpg', 'A101_4.jpg'),
(2, 'A102', 'A102_1.jpg', 'A102_2.jpg', 'A102_3.jpg', 'A102_4.jpg'),
(3, 'A103', 'A103_1.jpg', 'A103_2.jpg', 'A103_3.jpg', 'A103_4.jpg'),

(4, 'A201', 'A201_1.jpg', 'A201_2.jpg', 'A201_3.jpg', 'A201_4.jpg'),
(5, 'A202', 'A202_1.jpg', 'A202_2.jpg', 'A202_3.jpg', 'A202_4.jpg'),
(6, 'A203', 'A203_1.jpg', 'A203_2.jpg', 'A203_3.jpg', 'A203_4.jpg'),
(7, 'A204', 'A204_1.jpg', 'A204_2.jpg', 'A204_3.jpg', 'A204_4.jpg'),

(8, 'A301', 'A301_1.jpg', 'A301_2.jpg', 'A301_3.jpg', 'A301_4.jpg'),
(9, 'A302', 'A302_1.jpg', 'A302_2.jpg', 'A302_3.jpg', 'A302_4.jpg'),
(10, 'A303', 'A303_1.jpg', 'A303_2.jpg', 'A303_3.jpg', 'A303_4.jpg'),
(11, 'A304', 'A304_1.jpg', 'A304_2.jpg', 'A304_3.jpg', 'A304_4.jpg'),
(12, 'A305', 'A305_1.jpg', 'A305_2.jpg', 'A305_3.jpg', 'A305_4.jpg'),

(13, 'D101', 'D101_1.jpg', 'D101_2.jpg', 'D101_3.jpg', 'D101_4.jpg'),
(14, 'D102', 'D102_1.jpg', 'D102_2.jpg', 'D102_3.jpg', 'D102_4.jpg'),
(15, 'D103', 'D103_1.jpg', 'D103_2.jpg', 'D103_3.jpg', 'D103_4.jpg'),
(16, 'D104', 'D104_1.jpg', 'D104_2.jpg', 'D104_3.jpg', 'D104_4.jpg'),
(17, 'D105', 'D105_1.jpg', 'D105_2.jpg', 'D105_3.jpg', 'D105_4.jpg'),
(18, 'D106', 'D106_1.jpg', 'D106_2.jpg', 'D106_3.jpg', 'D106_4.jpg'),
(19, 'D107', 'D107_1.jpg', 'D107_2.jpg', 'D107_3.jpg', 'D107_4.jpg'),

(20, 'D201', 'D201_1.jpg', 'D201_2.jpg', 'D201_3.jpg', 'D201_4.jpg'),
(21, 'D202', 'D202_1.jpg', 'D202_2.jpg', 'D202_3.jpg', 'D202_4.jpg'),
(22, 'D203', 'D203_1.jpg', 'D203_2.jpg', 'D203_3.jpg', 'D203_4.jpg'),
(23, 'D204', 'D204_1.jpg', 'D204_2.jpg', 'D204_3.jpg', 'D204_4.jpg'),
(24, 'D205', 'D205_1.jpg', 'D205_2.jpg', 'D205_3.jpg', 'D205_4.jpg'),

(25, 'F101', 'F101_1.jpg', 'F101_2.jpg', 'F101_3.jpg', 'F101_4.jpg'),
(26, 'F102', 'F102_1.jpg', 'F102_2.jpg', 'F102_3.jpg', 'F102_4.jpg'),
(27, 'F103', 'F103_1.jpg', 'F103_2.jpg', 'F103_3.jpg', 'F103_4.jpg'),

(28, 'F201', 'F201_1.jpg', 'F201_2.jpg', 'F201_3.jpg', 'F201_4.jpg'),
(29, 'F202', 'F202_1.jpg', 'F202_2.jpg', 'F202_3.jpg', 'F202_4.jpg'),

(30, 'F301', 'F301_1.jpg', 'F301_2.jpg', 'F301_3.jpg', 'F301_4.jpg'),
(31, 'F302', 'F302_1.jpg', 'F302_2.jpg', 'F302_3.jpg', 'F302_4.jpg'),
(32, 'F303', 'F303_1.jpg', 'F303_2.jpg', 'F303_3.jpg', 'F303_4.jpg'),
(33, 'F304', 'F304_1.jpg', 'F304_2.jpg', 'F304_3.jpg', 'F304_4.jpg'),
(34, 'F305', 'F305_1.jpg', 'F305_2.jpg', 'F305_3.jpg', 'F305_4.jpg'),

(35, 'PR101', 'PR101_1.jpg', 'PR101_2.jpg', 'PR101_3.jpg', 'PR101_4.jpg'),
(36, 'PR102', 'PR102_1.jpg', 'PR102_2.jpg', 'PR102_3.jpg', 'PR102_4.jpg'),
(37, 'PR103', 'PR103_1.jpg', 'PR103_2.jpg', 'PR103_3.jpg', 'PR103_4.jpg'),
(38, 'PR104', 'PR104_1.jpg', 'PR104_2.jpg', 'PR104_3.jpg', 'PR104_4.jpg'),
(39, 'PR105', 'PR105_1.jpg', 'PR105_2.jpg', 'PR105_3.jpg', 'PR105_4.jpg'),
(40, 'PR106', 'PR106_1.jpg', 'PR106_2.jpg', 'PR106_3.jpg', 'PR106_4.jpg'),

(41, 'PR201', 'PR201_1.jpg', 'PR201_2.jpg', 'PR201_3.jpg', 'PR201_4.jpg'),
(42, 'PR202', 'PR202_1.jpg', 'PR202_2.jpg', 'PR202_3.jpg', 'PR202_4.jpg'),
(43, 'PR203', 'PR203_1.jpg', 'PR203_2.jpg', 'PR203_3.jpg', 'PR203_4.jpg'),

(44, 'PR301', 'PR301_1.jpg', 'PR301_2.jpg', 'PR301_3.jpg', 'PR301_4.jpg'),
(45, 'PR302', 'PR302_1.jpg', 'PR302_2.jpg', 'PR302_3.jpg', 'PR302_4.jpg'),
(46, 'PR303', 'PR303_1.jpg', 'PR303_2.jpg', 'PR303_3.jpg', 'PR303_4.jpg'),

(47, 'PR401', 'PR401_1.jpg', 'PR401_2.jpg', 'PR401_3.jpg', 'PR401_4.jpg'),
(48, 'PR402', 'PR402_1.jpg', 'PR402_2.jpg', 'PR402_3.jpg', 'PR402_4.jpg'),
(49, 'PR403', 'PR403_1.jpg', 'PR403_2.jpg', 'PR403_3.jpg', 'PR403_4.jpg'),
(50, 'PR404', 'PR404_1.jpg', 'PR404_2.jpg', 'PR404_3.jpg', 'PR404_4.jpg'),
(51, 'PR405', 'PR405_1.jpg', 'PR405_2.jpg', 'PR405_3.jpg', 'PR405_4.jpg'),
(52, 'PR406', 'PR406_1.jpg', 'PR406_2.jpg', 'PR406_3.jpg', 'PR406_4.jpg'),

(53, 'S101', 'S101_1.jpg', 'S101_2.jpg', 'S101_3.jpg', 'S101_4.jpg'),
(54, 'S102', 'S102_1.jpg', 'S102_2.jpg', 'S102_3.jpg', 'S102_4.jpg'),
(55, 'S103', 'S103_1.jpg', 'S103_2.jpg', 'S103_3.jpg', 'S103_4.jpg'),
(56, 'S104', 'S104_1.jpg', 'S104_2.jpg', 'S104_3.jpg', 'S104_4.jpg'),
(57, 'S105', 'S105_1.jpg', 'S105_2.jpg', 'S105_3.jpg', 'S105_4.jpg'),
(58, 'S106', 'S106_1.jpg', 'S106_2.jpg', 'S106_3.jpg', 'S106_4.jpg'),
(59, 'S107', 'S107_1.jpg', 'S107_2.jpg', 'S107_3.jpg', 'S107_4.jpg'),
(60, 'S108', 'S108_1.jpg', 'S108_2.jpg', 'S108_3.jpg', 'S108_4.jpg'),

(61, 'S201', 'S201_1.jpg', 'S201_2.jpg', 'S201_3.jpg', 'S201_4.jpg'),
(62, 'S202', 'S202_1.jpg', 'S202_2.jpg', 'S202_3.jpg', 'S202_4.jpg'),
(63, 'S203', 'S203_1.jpg', 'S203_2.jpg', 'S203_3.jpg', 'S203_4.jpg'),
(64, 'S204', 'S204_1.jpg', 'S204_2.jpg', 'S204_3.jpg', 'S204_4.jpg'),
(65, 'S205', 'S205_1.jpg', 'S205_2.jpg', 'S205_3.jpg', 'S205_4.jpg'),

(66, 'AC101', 'AC101_1.jpg', 'AC101_2.jpg', 'AC101_3.jpg', 'AC101_4.jpg'),
(67, 'AC102', 'AC102_1.jpg', 'AC102_2.jpg', 'AC102_3.jpg', 'AC102_4.jpg'),
(68, 'AC103', 'AC103_1.jpg', 'AC103_2.jpg', 'AC103_3.jpg', 'AC103_4.jpg'),

(69, 'AC201', 'AC201_1.jpg', 'AC201_2.jpg', 'AC201_3.jpg', 'AC201_4.jpg'),
(70, 'AC202', 'AC202_1.jpg', 'AC202_2.jpg', 'AC202_3.jpg', 'AC202_4.jpg'),
(71, 'AC203', 'AC203_1.jpg', 'AC203_2.jpg', 'AC203_3.jpg', 'AC203_4.jpg'),

(72, 'AC301', 'AC301_1.jpg', 'AC301_2.jpg', 'AC301_3.jpg', 'AC301_4.jpg'),
(73, 'AC302', 'AC302_1.jpg', 'AC302_2.jpg', 'AC302_3.jpg', 'AC302_4.jpg'),
(74, 'AC303', 'AC303_1.jpg', 'AC303_2.jpg', 'AC303_3.jpg', 'AC303_4.jpg'),

(75, 'AC401', 'AC401_1.jpg', 'AC401_2.jpg', 'AC401_3.jpg', 'AC401_4.jpg'),
(76, 'AC402', 'AC402_1.jpg', 'AC402_2.jpg', 'AC402_3.jpg', 'AC402_4.jpg'),
(77, 'AC403', 'AC403_1.jpg', 'AC403_2.jpg', 'AC403_3.jpg', 'AC403_4.jpg'),

(78, 'AC501', 'AC501_1.jpg', 'AC501_2.jpg', 'AC501_3.jpg', 'AC501_4.jpg'),
(79, 'AC502', 'AC502_1.jpg', 'AC502_2.jpg', 'AC502_3.jpg', 'AC502_4.jpg'),
(80, 'AC503', 'AC503_1.jpg', 'AC503_2.jpg', 'AC503_3.jpg', 'AC503_4.jpg');

(81, 'AC601', 'AC601_1.jpg', 'AC601_2.jpg', 'AC601_3.jpg', 'AC601_4.jpg'),
(82, 'AC602', 'AC602_1.jpg', 'AC602_2.jpg', 'AC602_3.jpg', 'AC602_4.jpg'),
(83, 'AC603', 'AC603_1.jpg', 'AC603_2.jpg', 'AC603_3.jpg', 'AC603_4.jpg'),
(84, 'AC604', 'AC604_1.jpg', 'AC604_2.jpg', 'AC604_3.jpg', 'AC604_4.jpg'),

(85, 'AC701', 'AC701_1.jpg', 'AC701_2.jpg', 'AC701_3.jpg', 'AC701_4.jpg'),
(86, 'AC702', 'AC702_1.jpg', 'AC702_2.jpg', 'AC702_3.jpg', 'AC702_4.jpg'),
(87, 'AC703', 'AC703_1.jpg', 'AC703_2.jpg', 'AC703_3.jpg', 'AC703_4.jpg'),

(88, 'AC801', 'AC801_1.jpg', 'AC801_2.jpg', 'AC801_3.jpg', 'AC801_4.jpg'),
(89, 'AC802', 'AC802_1.jpg', 'AC802_2.jpg', 'AC802_3.jpg', 'AC802_4.jpg'),
(90, 'AC803', 'AC803_1.jpg', 'AC803_2.jpg', 'AC803_3.jpg', 'AC803_4.jpg'),

(91, 'AC901', 'AC901_1.jpg', 'AC901_2.jpg', 'AC901_3.jpg', 'AC901_4.jpg'),
(92, 'AC902', 'AC902_1.jpg', 'AC902_2.jpg', 'AC902_3.jpg', 'AC902_4.jpg'),
(93, 'AC903', 'AC903_1.jpg', 'AC903_2.jpg', 'AC903_3.jpg', 'AC903_4.jpg'),

(94, 'AC1001', 'AC1001_1.jpg', 'AC1001_2.jpg', 'AC1001_3.jpg', 'AC1001_4.jpg'),
(95, 'AC1002', 'AC1002_1.jpg', 'AC1002_2.jpg', 'AC1002_3.jpg', 'AC1002_4.jpg'),

(96, 'AC1101', 'AC1101_1.jpg', 'AC1101_2.jpg', 'AC1101_3.jpg', 'AC1101_4.jpg'),
(97, 'AC1102', 'AC1102_1.jpg', 'AC1102_2.jpg', 'AC1102_3.jpg', 'AC1102_4.jpg'),
(98, 'AC1103', 'AC1103_1.jpg', 'AC1103_2.jpg', 'AC1103_3.jpg', 'AC1103_4.jpg'),

(99, 'AC1201', 'AC1201_1.jpg', 'AC1201_2.jpg', 'AC1201_3.jpg', 'AC1201_4.jpg'),
(100, 'AC1202', 'AC1202_1.jpg', 'AC1202_2.jpg', 'AC1202_3.jpg', 'AC1202_4.jpg'),
(101, 'AC1203', 'AC1203_1.jpg', 'AC1203_2.jpg', 'AC1203_3.jpg', 'AC1203_4.jpg');








