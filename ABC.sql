CREATE DATABASE ABC_DB;
USE ABC_DB;

-- Admin Table
CREATE TABLE AdminTable (
    Admin_ID INT(2) PRIMARY KEY NOT NULL,
    Admin_username VARCHAR(20) NOT NULL,
    Admin_email VARCHAR(80) NOT NULL,
    Admin_password VARCHAR(255) NOT NULL
);

INSERT INTO AdminTable (Admin_ID, Admin_username, Admin_email, Admin_password)
VALUES
(1, 'brianna', 'briannapaula.agbing@letran.edu.ph', 'admin1'), 
(2, 'jewelynn', 'jewelynn.baldesancho@letran.edu.ph', 'admin2'), 
(3, 'adrienne', 'adriennerei.cabristante@letran.edu.ph', 'admin3');

    
-- User Table
CREATE TABLE UserTable (
  User_ID INT PRIMARY KEY NOT NULL,
  First_name VARCHAR(50) NOT NULL,
  Last_name VARCHAR(50) NOT NULL,
  Email VARCHAR(100) UNIQUE NOT NULL,
  Password VARCHAR(255) NOT NULL,
  Username VARCHAR(50) UNIQUE NOT NULL,
  Contact_number VARCHAR(15) UNIQUE NOT NULL,
  Date_of_birth DATE NOT NULL
);

DROP TABLE UserTable;
DROP TABLE AddressTable;
DROP TABLE OrderTable;
DROP TABLE PaymentTable;
DROP TABLE PurchasingTable;
DROP TABLE AdminTable;


-- Address Table
CREATE TABLE AddressTable (
  Address_ID INT PRIMARY KEY NOT NULL,
  User_ID INT NOT NULL,
  Street_Address VARCHAR(100) NOT NULL,
  Barangay VARCHAR(50) NOT NULL,
  City VARCHAR(50) NOT NULL,
  Province VARCHAR(50) NOT NULL,
  Zip_code VARCHAR(10) NOT NULL,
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
    Date DATE NOT NULL,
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
    Date DATE NOT NULL,
    FOREIGN KEY (User_ID) REFERENCES UserTable(User_ID),
    FOREIGN KEY (Product_ID) REFERENCES ProductTable(Product_ID)
);

-- Purchasing Table
CREATE TABLE PurchasingTable (
    Purchase_ID INT(5) PRIMARY KEY NOT NULL,
    Product_ID VARCHAR(6) NOT NULL,
    Order_ID INT(5) NOT NULL,
    Admin_ID INT(2) NOT NULL,
    Date DATE NOT NULL,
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
    Date DATE NOT NULL,
    FOREIGN KEY (Order_ID) REFERENCES OrderTable(Order_ID),
    FOREIGN KEY (User_ID) REFERENCES UserTable(User_ID)
);


INSERT INTO CategoryTable VALUES

(1, 'Action Cameras'),
(2, 'Digital Cameras'),
(3, 'Film Cameras'),
(4, 'Professional Cameras'),
(5, 'Studio and Broadcast Cameras'),
(6, 'Accessories');

ALTER TABLE ProductTable ADD COLUMN Stock INT NOT NULL DEFAULT 5;
SELECT* FROM ProductTable;
ALTER TABLE ProductTable
DROP COLUMN Stock;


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

-- DROP TABLE ProductTable;
-- DROP DATABASE ABC_DB;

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

(1, 'A101', 'A101_1.webp', 'A101_2.webp', 'A101_3.webp', NULL),
(2, 'A102', 'A102_1.jpg', 'A102_2.jpg', 'A102_3.jpeg', 'A102_4.jpg'),
(3, 'A103', 'A103_1.webp', 'A103_2.webp', 'A103_3.jpg', NULL),

(4, 'A201', 'A201_1.webp', 'A201_2.jpeg', 'A201_3.webp', 'A201_4.webp'),
(5, 'A202', 'A202_1.webp', 'A202_2.webp', 'A202_3.webp', 'A202_4.webp'),
(6, 'A203', 'A203_1.webp', 'A203_2.webp', 'A203_3.webp', 'A203_4.webp'),
(7, 'A204', 'A204_1.webp', 'A204_2.jpeg', 'A204_3.ong', 'A204_4.webp'),

(8, 'A301', 'A301_1.webp', 'A301_2.webp', 'A301_3.webp', 'A301_4.webp'),
(9, 'A302', 'A302_1.jpg', 'A302_2.webp', 'A302_3.jpg', 'A302_4.jpg'),
(10, 'A303', 'A303_1.jpg', 'A303_2.webp', 'A303_3.webp', 'A303_4.jpg'),
(11, 'A304', 'A304_1.png', 'A304_2.jpg', 'A304_3.jpg', NULL),
(12, 'A305', 'A305_1.jpg', 'A305_2.jpg', 'A305_3.jpg', 'A305_4.jpg'),

(13, 'D101', 'D101_1.png', 'D101_2.jpg', 'D101_3.jpg', NULL),
(14, 'D102', 'D102_1.webp', 'D102_2.jpg', 'D102_3.jpg', NULL),
(15, 'D103', 'D103_1.webp', 'D103_2.jpg', 'D103_3.jpg', 'D103_4.jpg'),
(16, 'D104', 'D104_1.png', 'D104_2.jpg', 'D104_3.jpg', 'D104_4.jpg'),
(17, 'D105', 'D105_1.png', 'D105_2.webp', 'D105_3.webp', NULL),
(18, 'D106', 'D106_1.avif', 'D106_2.webp', 'D106_3.avif', 'D106_4.webp'),
(19, 'D107', 'D107_1.webp', 'D107_2.jpg', 'D107_3.jpg', NULL),

(20, 'D201', 'D201_1.jpg', 'D201_2.jpg', 'D201_3.jpeg', 'D201_4.jpg'),
(21, 'D202', 'D202_1.jpg', 'D202_2.jpg', 'D202_3.jpg', 'D202_4.jpg'),
(22, 'D203', 'D203_1.webp', 'D203_2.webp', 'D203_3.webp', NULL),
(23, 'D204', 'D204_1.jpg', 'D204_2.webp', 'D204_3.jpeg', 'D204_4.webp'),
(24, 'D205', 'D205_1.jpeg', 'D205_2.webp', 'D205_3.jpg', NULL),

(25, 'F101', 'F101_1.png', 'F101_2.jpg', NULL, NULL),
(26, 'F102', 'F102_1.jpg', 'F102_2.webp', NULL, NULL),
(27, 'F103', 'F103_1.webp', 'F103_2.avif', 'F103_3.webp', NULL),

(28, 'F201', 'F201_1.jpg', 'F201_2.jpg', NULL, NULL),
(29, 'F202', 'F202_1.jpg', 'F202_2.jpg', NULL, NULL),

(30, 'F301', 'F301_1.webp', 'F301_2.jpg', 'F301_3.webp', NULL),
(31, 'F302', 'F302_1.webp', 'F302_2.jpg', 'F302_3.webp', NULL),
(32, 'F303', 'F303_1.webp', 'F303_2.webp', 'F303_3.jpg', NULL),
(33, 'F304', 'F304_1.webp', 'F304_2.jpg', 'F304_3.webp', NULL),
(34, 'F305', 'F305_1.avif', 'F305_2.jpg', 'F305_3.webp', NULL),

(35, 'PR101', 'PR101_1.jpg', 'PR101_2.jpg', 'PR101_3.jpg', NULL),
(36, 'PR102', 'PR102_1.jpeg', 'PR102_2.jpeg', 'PR102_3.jpeg', NULL),
(37, 'PR103', 'PR103_1.jpeg', 'PR103_2.jpeg', 'PR103_3.jpeg', NULL),
(38, 'PR104', 'PR104_1.jpeg', 'PR104_2.jpeg', 'PR104_3.jpeg', NULL),
(39, 'PR105', 'PR105_1.jpeg', 'PR105_2.jpeg', 'PR105_3.jpeg', NULL),
(40, 'PR106', 'PR106_1.jpg', 'PR106_2.jpg', 'PR106_3.jpg', NULL),

(41, 'PR201', 'PR201_1.jpeg', 'PR201_2.jpeg', 'PR201_3.jpeg', NULL),
(42, 'PR202', 'PR202_1.jpg', 'PR202_2.jpg', 'PR202_3.jpg', NULL),
(43, 'PR203', 'PR203_1.jpg', 'PR203_2.jpg', 'PR203_3.jpg', NULL),

(44, 'PR301', 'PR301_1.jpg', 'PR301_2.jpg', 'PR301_3.jpg', NULL),
(45, 'PR302', 'PR302_1.jpg', 'PR302_2.jpg', 'PR302_3.jpg', NULL),
(46, 'PR303', 'PR303_1.jpg', 'PR303_2.jpg', 'PR303_3.jpg', NULL),

(47, 'PR401', 'PR401_1.jpeg', 'PR401_2.jpg', 'PR401_3.jpg', NULL),
(48, 'PR402', 'PR402_1.jpg', 'PR402_2.jpg', 'PR402_3.jpg', NULL),
(49, 'PR403', 'PR403_1.jpg', 'PR403_2.jpg', 'PR403_3.jpg', NULL),
(50, 'PR404', 'PR404_1.jpg', 'PR404_2.jpg', 'PR404_3.jpg', NULL),
(51, 'PR405', 'PR405_1.jpg', 'PR405_2.jpg', 'PR405_3.jpg', NULL),
(52, 'PR406', 'PR406_1.jpg', 'PR406_2.jpg', 'PR406_3.jpg', NULL),

(53, 'S101', 'S101_1.jpg', 'S101_2.jpg', 'S101_3.jpg', NULL),
(54, 'S102', 'S102_1.jpg', 'S102_2.jpg', 'S102_3.jpg', NULL),
(55, 'S103', 'S103_1.jpg', 'S103_2.jpg', 'S103_3.jpg', NULL),
(56, 'S104', 'S104_1.jpg', 'S104_2.jpg', 'S104_3.jpg', NULL),
(57, 'S105', 'S105_1.jpg', 'S105_2.jpg', 'S105_3.jpg', NULL),
(58, 'S106', 'S106_1.jpg', 'S106_2.jpg', 'S106_3.jpg', NULL),
(59, 'S107', 'S107_1.jpg', 'S107_2.jpg', 'S107_3.jpg', NULL),
(60, 'S108', 'S108_1.jpg', 'S108_2.jpg', 'S108_3.jpg', NULL),

(61, 'S201', 'S201_1.jpg', 'S201_2.jpg', 'S201_3.jpg', NULL),
(62, 'S202', 'S202_1.jpg', 'S202_2.jpg', 'S202_3.jpg', NULL),
(63, 'S203', 'S203_1.jpg', 'S203_2.jpg', 'S203_3.jpg', NULL),
(64, 'S204', 'S204_1.jpg', 'S204_2.jpg', 'S204_3.jpg', NULL),
(65, 'S205', 'S205_1.jpg', 'S205_2.jpg', 'S205_3.jpg', NULL),

(66, 'AC101', 'AC101_1.jpg', 'AC101_2.jpg', NULL, NULL),
(67, 'AC102', 'AC102_1.jpg', 'AC102_2.jpg', NULL, NULL),
(68, 'AC103', 'AC103_1.jpg', 'AC103_2.jpg', NULL, NULL),

(69, 'AC201', 'AC201_1.jpg', 'AC201_2.jpg', NULL, NULL),
(70, 'AC202', 'AC202_1.jpg', 'AC202_2.jpg', NULL, NULL),
(71, 'AC203', 'AC203_1.jpg', 'AC203_2.jpg', NULL, NULL),

(72, 'AC301', 'AC301_1.jpg', 'AC301_2.jpg', NULL, NULL),
(73, 'AC302', 'AC302_1.jpg', 'AC302_2.jpg', NULL, NULL),
(74, 'AC303', 'AC303_1.jpg', 'AC303_2.jpg', NULL, NULL), -- _2

(75, 'AC401', 'AC401_1.jpg', 'AC401_2.jpg', NULL, NULL), -- _2
(76, 'AC402', 'AC402_1.jpg', 'AC402_2.jpg', NULL, NULL),
(77, 'AC403', 'AC403_1.jpg', 'AC403_2.jpg', NULL, NULL), -- _2

(78, 'AC501', 'AC501_1.jpg', 'AC501_2.jpg', NULL, NULL),
(79, 'AC502', 'AC502_1.jpg', 'AC502_2.jpg', NULL, NULL),
(80, 'AC503', 'AC503_1.jpg', 'AC503_2.jpg', NULL, NULL), -- _2

(81, 'AC601', 'AC601_1.jpg', 'AC601_2.jpg', NULL, NULL), -- _2
(82, 'AC602', 'AC602_1.jpg', 'AC602_2.jpg', NULL, NULL), -- _2
(83, 'AC603', 'AC603_1.jpg', 'AC603_2.jpg', NULL, NULL), -- _2
(84, 'AC604', 'AC604_1.jpg', 'AC604_2.jpg', NULL, NULL), -- _2

(85, 'AC701', 'AC701_1.jpg', 'AC701_2.jpg', NULL, NULL),
(86, 'AC702', 'AC702_1.jpg', 'AC702_2.jpg', NULL, NULL),
(87, 'AC703', 'AC703_1.jpg', 'AC703_2.jpg', NULL, NULL),

(88, 'AC801', 'AC801_1.jpg', 'AC801_2.jpg', NULL, NULL), -- _2
(89, 'AC802', 'AC802_1.jpg', 'AC802_2.jpg', NULL, NULL), -- _2
(90, 'AC803', 'AC803_1.jpg', 'AC803_2.jpg', NULL, NULL), -- _2

(91, 'AC901', 'AC901_1.jpg', 'AC901_2.jpg', NULL, NULL),
(92, 'AC902', 'AC902_1.jpg', 'AC902_2.jpg', NULL, NULL),
(93, 'AC903', 'AC903_1.jpg', 'AC903_2.jpg', NULL, NULL),

(94, 'AC1001', 'AC1001_1.jpg', 'AC1001_2.jpg', NULL, NULL),
(95, 'AC1002', 'AC1002_1.jpg', 'AC1002_2.jpg', NULL, NULL),

(96, 'AC1101', 'AC1101_1.jpg', 'AC1101_2.jpg', NULL, NULL), -- _2
(97, 'AC1102', 'AC1102_1.jpg', 'AC1102_2.jpg', NULL, NULL), -- _2
(98, 'AC1103', 'AC1103_1.jpg', 'AC1103_2.jpg', NULL, NULL), -- _2

(99, 'AC1201', 'AC1201_1.jpg', 'AC1201_2.jpg', NULL, NULL),
(100, 'AC1202', 'AC1202_1.jpg', 'AC1202_2.jpg', NULL, NULL),
(101, 'AC1203', 'AC1203_1.jpg', 'AC1203_2.jpg', NULL, NULL);

CREATE TABLE DescriptionTable (
	Desc_ID INT(8) PRIMARY KEY NOT NULL,
    Category_ID INT(4) NOT NULL,
    Product_ID VARCHAR(8) NOT NULL,
    Dimension VARCHAR(200) NOT NULL,
    Features TEXT NOT NULL,
    FOREIGN KEY (Category_ID) REFERENCES CategoryTable(Category_ID),
    FOREIGN KEY (Product_ID) REFERENCES ProductTable(Product_ID)
);

DROP TABLE DescriptionTable;

INSERT INTO DescriptionTable (Desc_ID, Category_ID, Product_ID, Dimension, Features) VALUES

(1, 1, 'A101', '4.5×2.2×2.0 in', 'The Insta360 X3 is a versatile 360-degree action camera equipped with dual 1/2" 48MP sensors, enabling the capture of 5.7K 360° Active HDR videos and 72MP photos. Its 2.29-inch touchscreen facilitates intuitive control and real-time previews. The camera offers a 4K Single-Lens Mode for traditional wide-angle footage and a Me Mode that records 60fps video with the user centered in the frame. Waterproof up to 10 meters, the X3 is designed for rugged use and supports AI-powered editing, voice control, and live streaming, making it suitable for various creative applications.'),
(2, 1, 'A102', '2.8×2.8×2.4 in', 'The GoPro Max 360 is a robust 360-degree action camera capable of capturing 5.6K spherical videos and 16.6MP photos. It features Max HyperSmooth stabilization for smooth footage and six built-in microphones that deliver immersive 360° audio. The camera supports PowerPano for distortion-free panoramic shots and allows live streaming in 1080p. With a rugged design, the Max is waterproof up to 5 meters, making it ideal for adventurous shooting scenarios.'),
(3, 1, 'A103', '3.3×3.3×3.3 in', "The Ricoh THETA X is a compact 360-degree camera that records 5.7K videos at 30fps and captures high-resolution spherical images. It features a 2.25-inch TFT color LCD touchscreen with auto-brightness adjustment, enhancing user interaction. The magnesium alloy body provides durability, while the camera's lightweight design ensures portability. Enhanced image stabilization improves video quality, and the dedicated THETA+ app facilitates easy editing and sharing of 360° content."),

(4, 1, 'A201', '113 x 46 x 29 mm', "Co-engineered with Leica, the Insta360 Ace Pro 2 is an advanced action camera featuring a 1/1.3-inch 8K sensor that delivers superior image quality with 13.5 stops of dynamic range. It supports 8K video recording at 30fps and 4K at 60fps with Active HDR. The camera incorporates a dual AI chip for enhanced image processing and AI-powered editing. Its rugged design includes a 2.5-inch flip screen, and it's waterproof up to 12 meters, making it suitable for various shooting environments."),
(5, 1, 'A202', '4.0×2.5×2.2 in', 'The DJI OSMO Action 5 Pro is a high-performance action camera equipped with a next-generation 1/1.3" sensor and dual OLED high-brightness touchscreens. It offers 4K video recording, built-in 47GB storage, and supports advanced color modes like 10-bit, D-Log M, and HLG for professional-grade footage. The camera features a color temperature sensor, a 4nm high-performance chip, and connectivity options including Wi-Fi 6.0 and USB 3.0, catering to both casual users and professionals.'),
(6, 1, 'A203', '4.1×1.6×1.8 in', 'The DJI OSMO Pocket 3 is a compact gimbal camera featuring a powerful 1-inch CMOS sensor that delivers detailed imaging. It boasts a 2-inch rotatable touchscreen for flexible shooting angles and full-pixel fast focusing. The camera supports 4K video recording at 120fps and includes three-axis mechanical stabilization, ensuring smooth footage. Its intelligent features make it an excellent choice for capturing dynamic moments with ease.'),
(7, 1, 'A204', '2.7×2.8×2.4 in', 'The GoPro HERO 13 Black is a versatile action camera that introduces features like Burst Slo-Mo, allowing 400fps at 720p for 15 seconds, and 900p at 360fps. It supports 10-bit HLG HDR video, enhancing color depth and dynamic range. The camera includes GPS and data overlay capabilities, a new body design compatible with existing accessories, and improved battery connection points. With Wi-Fi 6 support, it offers faster connectivity and data transfer.'),

(8, 1, 'A301', '3.0×3.0×2.2 in', "The Autel Robotics Evo Lite+ drone features a 1-inch CMOS image sensor paired with Autel's intelligent moonlight algorithm, enabling it to capture crisp, vibrant details even in low-light conditions. The camera automatically balances overexposure and underexposure in high-contrast scenes, producing clearer images with more depth. This drone is designed for users seeking high-quality imaging performance in various lighting environments"),
(9, 1, 'A302', '5.0×4.0×2.0 in', 'The DJI Air 3 is an advanced drone equipped with dual primary cameras—a wide-angle and a 3x medium telephoto—both utilizing 1/1.3" CMOS sensors. It offers a maximum flight time of 46 minutes and features omnidirectional obstacle sensing for enhanced flight safety. The drone supports DJI O4 20km HD video transmission, ensuring high-quality live feeds and control over long distances.'),
(10, 1, 'A303', '(ultra-light, <249g) ~4.3×3.0×2.0 in', '4The DJI Mini 4 Pro is a lightweight drone, weighing under 249 grams, making it highly portable. It features 4K/60fps HDR True Vertical Shooting and omnidirectional obstacle sensing, enhancing both imaging and flight safety. The drone supports ActiveTrack 360° for dynamic subject tracking and offers a 20km FHD video transmission range, providing users with advanced capabilities in a compact form factor.'),
(11, 1, 'A304', '~4.5×4.5×3.0 in', "The DJI Avata 2 is an FPV drone designed to deliver an immersive flying experience. It features improved imaging capabilities, enhanced safety features, and extended battery life compared to its predecessor. The drone's design caters to users seeking adrenaline-pumping flights with reliable performance and high-quality video capture."),
(12, 1, 'A305', '6.0×5.5×3.5 in (folded)', 'The DJI Mavic 3 Pro is a flagship camera drone featuring a triple-lens system, including a 4/3 CMOS Hasselblad camera and dual telephoto lenses. This setup allows for multiple focal lengths, providing versatility in capturing various perspectives. The drone includes omnidirectional obstacle sensing and supports 15km HD video transmission, enhancing both imaging capabilities and flight safety for professional content creation.'),  

(13, 2, 'D101', '118×68×53 mm', '5MP CCD, 3x optical zoom', 'DIGIC processor, manual controls'),
(14, 2, 'D102', '128×75×55 mm', '40.2MP APS-C sensor, 23mm f/2 lens', 'IBIS, 6.2K video, film simulations'),
(15, 2, 'D103', '123.8×84×48.8 mm', '40.2MP sensor, 2.36M-dot EVF', 'Film simulation dial, IBIS'),
(16, 2, 'D104', '130×80.3×92.6 mm', '60MP full-frame sensor, 28mm f/1.7 lens', '8K video, IP52 rating'),
(17, 2, 'D105', '109.4×61.9×35.2 mm', '24.2MP APS-C sensor, 40mm equiv. lens', 'IBIS, compact design'),
(18, 2, 'D106', '102×58×43 mm', '20.1MP 1" sensor, 24–200mm zoom', 'Real-time Eye AF, 4K video'),
(19, 2, 'D107', '105.5×60×46.4 mm', '20.1MP 1" sensor, 20mm f/2 lens', 'Vlogging features, flip screen'),

(20, 2, 'D201', '109.6×71×27.8 mm', '16.4MP sensor, 5x optical zoom', 'Waterproof to 25m, shockproof'),
(21, 2, 'D202', '140×79×88 mm', '16.5MP APS-C sensor, 23mm f/1.7 lens', 'Waterproof to 15m, shockproof'),
(22, 2, 'D203', '112×66×29 mm', '16MP sensor, 5x optical zoom', 'Waterproof to 30m, GPS'),
(23, 2, 'D204', '113×65×33 mm', '12MP sensor, 4x optical zoom', 'Waterproof to 15m, macro modes'),
(24, 2, 'D205', '116.7×76.1×37.3 mm', '20.4MP sensor, 4.6x zoom', 'Waterproof to 31m, EVF'),

(25, 3, 'F101', '115×54×34 mm', '27-exposure ISO 400 film', 'Built-in flash, focus-free'),
(26, 3, 'F102', 'Approx. 115×60×34 mm', '27-exposure ISO 400 B&W film', 'Built-in flash, 30mm lens'),   
(27, 3, 'F103', '124×66×36 mm', '27-exposure ISO 800 film', 'Built-in flash, focus-free'),

(28, 3, 'F201', '~120×65×35 mm', '27-exposure ISO 400 film, 31mm lens', 'Built-in flash, simple operation'),
(29, 3, 'F202', '~115×60×33 mm', '35mm film, reloadable, fixed-focus lens', 'Color gel filters, built-in flash'),

(30, 3, 'F301', '87×122.9×36 mm', '1/5-inch CMOS sensor, 2560×1920 pixels', '10 lens & film effects, Bluetooth'),
(31, 3, 'F302', '82.5×122.9×36.7 mm', '1/5-inch CMOS sensor, 2560×1920 pixels', 'Sound recording, remote shooting'),
(32, 3, 'F303', '150.2×112.2×96 mm', 'i-Type & 600 film, autofocus, built-in flash', 'Bluetooth, app-controlled modes'),
(33, 3, 'F304', '150×112×95 mm', 'i-Type & 600 film, fixed-focus lens', 'Built-in flash, self-timer'),
(34, 3, 'F305', '120×75×25 mm', '10MP sensor, ZINK 2×3" prints', 'No screen, instant printing'),

(35, 4, 'PR101', '138.4×97.5×88.4 mm', '20MP full-frame CMOS, 4K video', 'IBIS, Dual Pixel AF II'),
(36, 4, 'PR102', '134.6×92.8×63.8 mm', '26.1MP APS-C sensor, 4K/60p video', 'IBIS, film simulations'),
(37, 4, 'PR103', '134×100.5×69.5 mm', '24.5MP full-frame sensor, 4K video', 'Dual EXPEED 6 processors'),    
(38, 4, 'PR104', '134.1×90.9×68.9 mm', '20MP Four Thirds sensor, 4K video', 'IBIS, weather-sealed body'),
(39, 4, 'PR105', '138.5×98.1×87.4 mm', '20.3MP Micro Four Thirds sensor, 4K/60p video', 'IBIS, professional video features'),
(40, 4, 'PR106', '126.9×95.6×73.7 mm', '24.2MP full-frame sensor, 4K video', '5-axis IBIS, Eye AF'),

(41, 4, 'PR201', '150.7×116.4×75.9 mm', '30.4MP full-frame CMOS, 4K video', 'Dual Pixel AF, GPS'),
(42, 4, 'PR202', '158×167.6×82.6 mm', '20.1MP full-frame CMOS, 5.5K video', 'Dual CFexpress slots, 16 fps'),
(43, 4, 'PR203', '146×124×78.5 mm', '45.7MP full-frame sensor, 4K video', 'Back-illuminated sensor, 7 fps'),

(44, 4, 'PR301', '123×77×105 mm', '20.2MP 1" CMOS, 25x zoom (24–600mm)', 'Wi-Fi/NFC, 1080p60 video, tilting LCD'),
(45, 4, 'PR302', '146×119×181 mm', '16MP sensor, 125x zoom (24–3000mm)', '4K video, Moon & Bird modes'),
(46, 4, 'PR303', '136.8×98.5×130.7 mm', '20.1MP 1" sensor, 16x zoom', '4K video, 5-axis stabilization'),

(47, 4, 'PR401', '150×104.2×87.2 mm', '102MP medium format sensor', 'IBIS, 4K video, weather-sealed'),
(48, 4, 'PR402', '147.5×113.8×91.4 mm', '51.4MP medium format sensor', 'Detachable EVF, tilting LCD'),
(49, 4, 'PR403', '102×91×84 mm (with CFV II 50C)', '50MP medium format CMOS', 'Modular design, vintage lens support'),
(50, 4, 'PR404', '148×97×70 mm', '50MP medium format CMOS', 'Touchscreen, USB-C, Wi-Fi'),
(51, 4, 'PR405', '156×117×123 mm', '51.4MP medium format sensor', 'Weather-sealed, tilting LCD'),
(52, 4, 'PR406', '152×135×160 mm', '150MP medium format sensor', 'Capture One integration, Ethernet'),

(53, 5, 'S101', '156×115×153 mm', '4.5K large-format sensor', 'ARRI color science, PL mount'),
(54, 5, 'S102', '193×146×205 mm', '4K 2/3" sensor, B4 mount', 'ND filters, dual CFast slots'),
(55, 5, 'S103', '191×258×433 mm', '1" CMOS, 15x zoom lens', '4K 60p, HDR, HEVC recording'),
(56, 5, 'S104', '342×267×160 mm', '2/3" MOS, AVC-ULTRA codecs', 'Dual SDI, wireless LAN'),
(57, 5, 'S105', '102×102×102 mm', '6K Super35 global shutter', 'Compact, RF mount, 16+ stops DR'),
(58, 5, 'S106', '116×153×114 mm', '4K full-frame CMOS sensor', 'S-Cinetone, fast hybrid AF'),
(59, 5, 'S107', '142.5×149×307.8 mm', '6K full-frame sensor', 'Dual Base ISO, 10-bit 4:2:2'),
(60, 5, 'S108', '147×146×172 mm', '6K full-frame sensor', 'Dual Base ISO, PL mount'),

(61, 5, 'S201', '~124×140×160 mm', 'Up to 4K UHD recording, 14+ stops dynamic range', 'ALEXA image quality, up to 200fps, natural skin tones'),
(62, 5, 'S202', '202×209×146 mm', '12K Super 35 sensor (80MP), 14 stops dynamic range', 'Interchangeable PL mount, built-in ND filters, dual CFast and UHS-II SD card recorders, SuperSpeed USB-C expansion port'),
(63, 5, 'S203', '~180×160×250 mm', 'Native 4K UHD, HDR support', 'High-speed imaging, flexible format support'),
(64, 5, 'S204', '~180×160×250 mm', '2/3" 3MOS sensor, 1080p at 240fps', 'High-speed recording, HDR support'),
(65, 5, 'S205', '~140×100×130 mm', '8K Super 35 sensor (35.4MP), 16.5+ stops dynamic range', 'Modular design, REDCODE RAW recording'),

(66, 6, 'AC101', '31×18×52 cm', 'Holds DSLR with lens, 15" laptop compartment', 'Modular accessories, all-weather cover'),
(67, 6, 'AC102', '~30×20×50 cm', 'Customizable dividers, laptop compartment', 'Water-resistant, durable materials'),
(68, 6, 'AC103', '~30×20×15 cm', 'Fits DSLR or mirrorless camera, 1-2 lenses', 'Waxed canvas/leather, removable strap'),

(69, 6, 'AC201', '~56×38×21 mm', '7.2V, 1865mAh lithium-ion battery', 'Compatible with select Canon DSLRs'),
(70, 6, 'AC202', '~47×32×15 mm', '7.2V, 1260mAh lithium-ion battery', 'Improved heat resistance for video'),
(71, 6, 'AC203', '~35×30×12 mm', '3.85V, 1720mAh lithium-ion battery', 'Enhanced cold-weather performance'),

(72, 6, 'AC301', '~68×61×28 mm', 'Dual USB-C ports, up to 60W output', 'GaN technology, compact design'),
(73, 6, 'AC302', '~95×70×35 mm', 'Battery charger for Nikon EN-EL15 series', 'LED charging indicator'),
(74, 6, 'AC303', '~95×70×35 mm', 'Battery charger for Canon LP-E6 series', 'LED charging indicator'), -- _2

(75, 6, 'AC401', '~145×111×85 mm', 'Holds 2 LP-E6 batteries, vertical controls', 'Shutter release, multi-controller, AF button'), -- _2
(76, 6, 'AC402', '~135×50×100 mm', 'Holds 2 NP-W126S batteries, vertical controls', 'Boost mode, extended 4K recording'),
(77, 6, 'AC403', '~289×207×65 mm', '4500mAh Li-ion, dual flash ports', '900–1800 full-power flashes, 1s recycle'), -- _2

(78, 6, 'AC501', ' Varies by model (e.g., 24" x 24")', 'Silver interior, quick setup', 'Deep parabolic design, travel-friendly'),
(79, 6, 'AC502', '51×51×51 mm', '400 lumens, 5700K, 90+ CRI', 'App-controlled, waterproof to 30 ft'),
(80, 6, 'AC503', '~130×100×100 mm', 'Silicone diffuser, magnetic mount', '300% light spread, 360° rotation'), -- _2

(81, 6, 'AC601', '35mm roll film', 'ISO 50, vivid colors, fine grain', 'Ideal for landscapes, daylight use'),
(82, 6, 'AC602', '8.8×10.7 cm', 'ISO 680, integral 600 film', 'Vivid colors, 30–40 min development'),
(83, 6, 'AC603', '35mm roll film', 'ISO 400, fine grain, natural skin tones', 'Versatile for various lighting'), 
(84, 6, 'AC604', '107×88 mm', 'ISO 640, color instant film', 'Built-in battery, white frame'), 

(85, 6, 'AC701', '103.2×117.3 mm', '85mm focal length, f/1.2 aperture', 'Aspherical & UD elements, fast AF'),
(86, 6, 'AC702', '88.5×202.5 mm', '70–200mm zoom, f/2.8 aperture', 'Fast AF, VR stabilization'),
(87, 6, 'AC703', '88×200 mm', '70–200mm zoom, f/2.8 aperture', 'G Master optics, OSS'),

(88, 6, 'AC801', '~21×2.2 cm', 'Supercardioid, +20dB gain knob', 'Stepless analog gain, bump guard'), -- _2
(89, 6, 'AC802', '44×45.3×18.3 mm', 'Dual-channel, 200m range', 'On-board recording, USB & TRS output'), -- _2
(90, 6, 'AC803', '~82×64×24 mm (transmitter)', 'UHF wireless, 100m range', 'ME 2-II lav mic, 8h battery life'), -- _2

(91, 6, 'AC901', 'Adjustable fit', 'Ergonomic design, distributes weight', 'High-impact clips, nylon webbing, aluminum lever'),
(92, 6, 'AC902', 'Adjustable 120–130 cm', 'Dual-tone leather, metal split rings', 'Made in Italy, camera hangs ~58 cm from neck'),
(93, 6, 'AC903', 'Varies by size (Small, Medium, Large)', 'Bridle leather, holds up to 3 cameras', 'Cross-body design, quick access'),

(94, 6, 'AC1001', '122×98×70 mm', 'Adjustable hard stops, marker disc', 'Compatible with 15mm & 19mm rods'),
(95, 6, 'AC1002', '147.4×203.6×372.8 mm', '3-axis gimbal, 2.2 kg payload', 'Foldable quick release plate, motor lock'),

(96, 6, 'AC1101', '2.13×1.73×0.04 inches', 'Up to 1700MB/s read speed', 'Waterproof, supports 8K video'), -- _2
(97, 6, 'AC1102', 'Standard SD card size', 'Up to 300MB/s read, 260MB/s write', 'Vibration and X-ray proof'), -- _2
(98, 6, 'AC1103', 'Standard SD card size', 'Up to 300MB/s read, 299MB/s write', 'Crush, shock, and waterproof (IP68)'), -- _2

(99, 6, 'AC1201', 'Varies by model', 'Supports up to 6kg, 65mm flat base', 'Pan & tilt lock, 6-step counterbalance'),
(100, 6, 'AC1202', 'Folded: 42.5 cm; Extended: 153 cm', 'Carbon fiber, supports up to 10kg', '180° leg folding system'),
(101, 6, 'AC1203', '8.5×11×38 cm', 'Supports up to 4kg, fluid video head', 'Flexible legs, aluminum build');