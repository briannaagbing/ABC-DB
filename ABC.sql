CREATE DATABASE ABC_DB;
USE ABC_DB;

-- Admin Table
CREATE TABLE AdminTable (
    Admin_ID INT PRIMARY KEY AUTO_INCREMENT,
    Admin_username VARCHAR(50) NOT NULL UNIQUE,
    Admin_email VARCHAR(100) NOT NULL UNIQUE,
    Admin_password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
    
-- User Table
CREATE TABLE UserTable (
  User_ID INT AUTO_INCREMENT PRIMARY KEY NOT NULL,
  First_name VARCHAR(50) NOT NULL,
  Last_name VARCHAR(50) NOT NULL,
  Email VARCHAR(100) UNIQUE NOT NULL,
  Password VARCHAR(255) NOT NULL,
  Username VARCHAR(50) UNIQUE NOT NULL,
  Contact_number VARCHAR(15) UNIQUE NOT NULL,
  Date_of_birth DATE NOT NULL
);

ALTER TABLE UserTable ADD COLUMN Profile_Picture VARCHAR(255) NULL DEFAULT NULL;
DROP TABLE UserTable;
DROP TABLE AddressTable;
DROP TABLE OrderTable;
DROP TABLE PaymentTable;
DROP TABLE PurchasingTable;
DROP TABLE AdminTable;


-- Address Table
CREATE TABLE AddressTable (
  Address_ID INT AUTO_INCREMENT PRIMARY KEY NOT NULL,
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

ALTER TABLE OrderTable
ADD COLUMN order_status VARCHAR(20) NOT NULL DEFAULT 'Pending' AFTER Date;

ALTER TABLE OrderTable MODIFY COLUMN Date DATETIME NOT NULL;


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

UPDATE ProductTable
SET Product_name = 'CFExpress Type B (ProGrade Digital, SanDisk Extreme' 
WHERE Product_ID = 'AC1101';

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

(13, 2, 'D101', '118×68×53 mm', "The Canon PowerShot V1 is a compact camera designed for video content creators. It features a 1.4-inch CMOS sensor capable of capturing 22.3-megapixel still images and 4K video at 60p. The camera includes a 16-50mm wide-angle lens and utilizes Canon's Dual Pixel AF II system for advanced autofocus and subject tracking. Additional features include LCD screen, built-in cooling fan for extended 4K recording, and connectivity options such as Bluetooth, Wi-Fi, and USB-C. The V1 also offers video customization modes and a product demo mode, catering to vloggers and online video creators."),
(14, 2, 'D102', '128×75×55 mm', 'The Fujifilm X100VI is the sixth generation of the X100 series, featuring a 40.2-megapixel APS-C X-Trans CMOS 5 HR sensor and the X-Processor 5. It offers up to 6.0-stop in-body image stabilization (IBIS), AI-driven autofocus, and an advanced hybrid viewfinder. The camera supports 6.2K video capture and 10-bit recording, along with 14 film simulations and a built-in 4EV ND filter. Its design remains largely identical to its predecessor, the X100V, with minor weight and thickness increases.'),
(15, 2, 'D103', '123.8×84×48.8 mm', 'The Fujifilm X-T50 is a mid-range APS-C mirrorless camera featuring a 40MP X-Trans CMOS 5 HR sensor and in-body image stabilization. It includes subject recognition autofocus, a 2.36 million dot electronic viewfinder with a 0.62x magnification ratio, and a two-way tilt LCD touchscreen. The camera offers 20 film simulation effects, including a dozen easily accessible via a dedicated dial. Its compact, retro-styled body makes it suitable for both casual and professional photography.'),
(16, 2, 'D104', '130×80.3×92.6 mm', 'The Leica Q3 is a full-frame compact digital camera featuring a 60MP BSI CMOS sensor with Triple Resolution Technology, allowing for 60MP, 36MP, or 18MP image capture. It comes with a Summilux 28mm f/1.7 ASPH. fixed lens with an integrated macro mode. The camera includes a hybrid autofocus system combining phase detection, contrast detection, depth from defocus, and AI. Additional features are a tiltable 3" display, a 5.67MP OLED viewfinder, 8K video recording capabilities, and IP52 ingress protection.'),
(17, 2, 'D105', '109.4×61.9×35.2 mm', "The Ricoh GR IIIx is a compact camera equipped with a 24.24-megapixel APS-C CMOS sensor and a 26.1mm (approx. 40mm equivalent) f/2.8 lens. It features a 3-axis, 4-stop shake reduction system, providing high-quality, high-resolution images with sharp imaging and high contrast. The camera's compact design makes it suitable for street and travel photography."),
(18, 2, 'D106', '102×58×43 mm', 'The Sony Cyber-shot DSC-RX100 VII is a compact camera featuring a 1-inch stacked CMOS sensor and a 24-200mm zoom lens. It offers 0.02-second super-fast autofocus, Real-time Tracking, and Real-time Eye AF. The camera includes enhanced image stabilization and an external microphone jack for high-quality movie shooting. Its compact body makes it suitable for travel and everyday photography.'),
(19, 2, 'D107', '105.5×60×46.4 mm', 'The Sony ZV-1F is a pocket-sized camera designed for vloggers and online video creators. It features a 1.0-type Exmor RS CMOS sensor with approximately 20.1 megapixels and a ZEISS Tessar T* 20mm f/2.0 fixed lens. The camera offers 4K video recording, a fully articulating LCD screen, and a three-capsule microphone for high-quality audio. Its user-friendly features make it ideal for content creation on the go.'),

(20, 2, 'D201', '109.6×71×27.8 mm', 'The Fujifilm FinePix XP140 is a rugged compact camera featuring a 16.4-megapixel back-illuminated CMOS sensor. It is waterproof up to 25 meters (82 feet), freezeproof to -10°C (14°F), shockproof from heights up to 1.8 meters (5.9 feet), and dustproof. The camera includes CMOS-shift Optical Image Stabilization to minimize image blur and has a battery life capable of capturing up to 240 images on a full charge. '),
(21, 2, 'D202', '140×79×88 mm', 'The Leica X-U (Typ 113) is a rugged camera designed for extreme environments. It features a 16.2MP APS-C CMOS sensor and a 23mm f/1.7 Summilux lens (35mm equivalent). The camera is waterproof, dustproof, and shockproof, making it suitable for underwater and adventure photography.'),
(22, 2, 'D203', '112×66×29 mm', 'The Nikon Coolpix W300 is a rugged compact camera featuring a 16MP BSI CMOS sensor and a 5x optical zoom lens. It is waterproof down to 30 meters (100 feet), shockproof, freezeproof, and dustproof. The camera offers 4K UHD video recording, built-in GPS, eCompass, altimeter, depth gauge, and a bright LED light for low-light conditions.'),
(23, 2, 'D204', '113×65×33 mm', 'The OM System Tough TG-7 is a rugged camera designed for extreme conditions. It features a 12MP BSI CMOS sensor and is waterproof up to 15 meters (50 feet). The camera offers 4K video recording, high-speed video capabilities, and vertical video support. Its sealing and double lock construction ensure durability in harsh environments.'),
(24, 2, 'D205', '116.7×76.1×37.3 mm', 'The Panasonic Lumix TS7 (also known as FT7) is a rugged compact camera featuring a 20.4MP BSI-CMOS sensor and a 28-128mm equivalent F3.3-5.9 lens. It is waterproof to 31 meters (102 feet), shockproof, freezeproof, and pressure resistant. The camera includes a built-in electronic viewfinder, 3-inch LCD display, and can record 4K video at 24p or 30p.'),

(25, 3, 'F101', '115×54×34 mm', "The Fujifilm QuickSnap Flash 400 is a user-friendly, single-use camera pre-loaded with ISO 400 speed film, offering 27 exposures. It features a built-in flash with an effective range of 1 to 3 meters (approximately 3 to 10 feet), making it suitable for both indoor and outdoor photography. The camera's compact design and continuous flash switch allow for easy operation, enabling users to capture sharp images effortlessly. Its inverted Galilean-type plastic lens finder aids in accurate framing, and the camera's dimensions (115 x 54 x 34 mm) and lightweight build (90g) make it convenient for on-the-go shooting."),
(26, 3, 'F102', 'Approx. 115×60×34 mm', "The Ilford HP5 Plus Single Use Camera is a straightforward, disposable camera loaded with 27 exposures of ISO 400 black and white film. It is equipped with a 30mm f/9.5 lens and a built-in flash effective up to 3 meters (10 feet), ensuring versatility in various lighting conditions. The camera's focus-free operation allows for sharp images from 1 meter (3 feet) to infinity. Additional features include a film advance mechanism, frame counter, and safety interlocks to prevent double exposures or blank frames, making it an ideal choice for those seeking a classic monochrome photography experience."),   
(27, 3, 'F103', '124×66×36 mm', "The Kodak FunSaver 35mm Single Use Camera is a convenient, one-time-use camera pre-loaded with 27 exposures of ISO 800 speed film. It features a built-in flash with a range of 4 to 10 feet, suitable for capturing images in various lighting conditions. The camera's focus-free operation and compact dimensions (4.9 x 2.6 x 1.4 inches) make it easy to use, providing vibrant color photographs with minimal effort."),

(28, 3, 'F201', '~120×65×35 mm', "The AgfaPhoto LeBox 400 Flash Camera is a single-use camera pre-loaded with 27 exposures of ISO 400 film. It includes a built-in flash with a 4-meter range that recharges automatically, ensuring readiness for the next shot. The camera's design emphasizes ease of use, making it suitable for capturing moments at parties, events, or during travel."),
(29, 3, 'F202', '~115×60×33 mm', "The Lomography Simple Use Reloadable Camera is a versatile 35mm film camera pre-loaded with color negative film and equipped with a built-in flash. It features a 31mm lens with an f/9 aperture and a fixed shutter speed of 1/120s. The camera's reloadable design allows users to experiment with different film types, and its compact size makes it convenient for everyday photography."),

(30, 3, 'F301', '87×122.9×36 mm', "The Fujifilm Instax Mini Evo is a hybrid instant camera that combines digital imaging with analog printing. It offers 10 lens effects and 10 film effects, allowing for 100 creative combinations. The camera features a 3-inch LCD screen for image preview and editing, and a manual print lever for instant photo printing. Its classic design is complemented by modern functionalities, including Bluetooth connectivity for smartphone integration."),
(31, 3, 'F302', '82.5×122.9×36.7 mm', "The Fujifilm Instax Mini LiPlay is a compact hybrid instant camera that functions as both a camera and a smartphone printer. It allows users to capture images and print them instantly or print photos directly from a smartphone via Bluetooth. Unique features include the ability to record audio with images, which can be played back by scanning a QR code printed on the photo. The camera also features a selfie mirror, built-in flash, and a USB Type-C port for charging."),
(32, 3, 'F303', '150.2×112.2×96 mm', 'The Polaroid Now+ is an advanced analog instant camera that offers enhanced creative control through its companion mobile app. It includes features such as aperture priority, tripod mode, and five lens filters for varied photographic effects. The camera boasts a rechargeable battery, accurate flash system, and is constructed using 40% recycled materials, reflecting a commitment to sustainability. '),
(33, 3, 'F304', '150×112×95 mm', "The Polaroid Originals OneStep 2 VF is a modern take on the classic instant camera, featuring a high-quality fixed-focus lens and a built-in flash. It is powered by a rechargeable lithium-ion battery with a 60-day life per charge. The camera's simple point-and-shoot functionality, combined with its retro design, makes it accessible for users seeking a straightforward instant photography experience."),
(34, 3, 'F305', '120×75×25 mm', 'The Polaroid Snap is a digital instant camera that combines modern imaging with instant printing capabilities. It features a 10-megapixel sensor and uses Zink Zero Ink technology to produce smudge-proof, full-color photos without the need for ink cartridges. The camera offers various shooting modes, including color, black and white, and sepia, and includes a self-timer, microSD card slot, and a pop-up optical viewfinder.'),

(35, 4, 'PR101', '138.4×97.5×88.4 mm', "The Canon EOS R6 is a full-frame mirrorless camera designed for both enthusiasts and professionals. It features a 20.1-megapixel CMOS sensor paired with the DIGIC X image processor, enabling up to 20 frames per second (fps) with the electronic shutter and 12 fps with the mechanical shutter. The camera boasts an ISO range of 100–102,400, expandable to 204,800, allowing for exceptional low-light performance. Its Dual Pixel CMOS AF II system offers 1,053 autofocus points, providing fast and accurate subject tracking, including eye, face, and animal detection. Supports 4K video recording at up to 60p and Full HD at up to 120p. Additionally, it incorporates a 5-axis in-body image stabilization system. It's includes a 3.0-inch vari-angle touchscreen LCD and a 3.69-million-dot electronic viewfinder."),
(36, 4, 'PR102', '134.6×92.8×63.8 mm', "The Fujifilm X-T4 is an APS-C mirrorless camera that combines robust still photography capabilities with advanced video features. It houses a 26.1-megapixel X-Trans CMOS 4 sensor and the X-Processor 4, delivering high-resolution images with excellent color reproduction. The camera introduces in-body image stabilization (IBIS) providing up to 6.5 stops of compensation, enhancing handheld shooting performance. For action photography, the X-T4 offers continuous shooting at up to 15 fps with the mechanical shutter and 20 fps with the electronic shutter. Videographers benefit from DCI 4K recording at 60p and Full HD at 240p for slow-motion effects. The X-T4 features a fully articulating 3.0-inch LCD touchscreen and a 3.69-million-dot electronic viewfinder, facilitating versatile shooting angles and accurate composition."),
(37, 4, 'PR103', '134×100.5×69.5 mm', "The Nikon Z6 II is a full-frame mirrorless camera that offers a balanced blend of speed, image quality, and versatility. It is equipped with a 24.5-megapixel BSI CMOS sensor and dual EXPEED 6 image processors, enabling continuous shooting at up to 14 fps. The camera's 273-point hybrid autofocus system includes Eye-Detection AF for both humans and animals, enhancing portrait and wildlife photography. The Z6 II supports 4K UHD video recording at up to 60p and offers 10-bit output with N-Log and HLG profiles for advanced color grading. Its 5-axis in-body vibration reduction system ensures steady shots across various shooting conditions. The camera also features dual card slots (CFexpress/XQD and SD UHS-II), a 3.2-inch tilting touchscreen LCD, and a 3.69-million-dot electronic viewfinder, providing flexibility and reliability for diverse shooting scenarios."),    
(38, 4, 'PR104', '134.1×90.9×68.9 mm', "The Olympus OM-D E-M1 Mark III is a Micro Four Thirds mirrorless camera tailored for photographers who require portability without compromising performance. It features a 20.4-megapixel Live MOS sensor and the TruePic IX image processor, delivering high-quality images with rich detail. The camera's standout feature is its 5-axis in-body image stabilization system, providing up to 7.5 stops of compensation when paired with compatible lenses. For high-resolution needs, the E-M1 Mark III offers a Handheld High Res Shot mode that produces 50MP images without the need for a tripod. Its autofocus system includes 121 cross-type phase-detection points, ensuring fast and accurate focusing. The camera supports 4K DCI and UHD video recording and includes a fully articulating 3.0-inch LCD touchscreen, making it suitable for both photographers and videographers on the move."),
(39, 4, 'PR105', '138.5×98.1×87.4 mm', "The Panasonic Lumix GH5 is a Micro Four Thirds mirrorless camera renowned for its video capabilities and solid performance in still photography. It features a 20.3-megapixel Digital Live MOS sensor without a low-pass filter, ensuring sharp and detailed images. The GH5 stands out with its ability to record 4K 10-bit 4:2:2 video internally at up to 60p, catering to professional videographers. Its 5-axis Dual I.S. 2 image stabilization system provides up to 5 stops of correction, enhancing handheld shooting stability. The camera offers continuous shooting at up to 12 fps with the mechanical shutter and 9 fps with continuous AF. Additional features include a high-resolution 3.2-inch articulating touchscreen LCD, a 3.68-million-dot OLED electronic viewfinder, dual SD card slots, and a durable magnesium alloy body that is both splash and dust-resistant."),
(40, 4, 'PR106', '126.9×95.6×73.7 mm', "The Sony Alpha a7 III is a full-frame mirrorless camera that delivers a compelling mix of resolution, speed, and low-light performance. It is equipped with a 24.2-megapixel back-illuminated Exmor R CMOS sensor and the BIONZ X image processor, offering high-quality images with excellent dynamic range. The camera's 693-point phase-detection autofocus system covers approximately 93% of the image area, ensuring fast and accurate subject tracking. It supports continuous shooting at up to 10 fps with both mechanical and electronic shutters. For videography, the a7 III records 4K UHD video using full pixel readout without pixel binning, resulting in high-resolution footage. The camera also features 5-axis in-body image stabilization, dual SD card slots, a 2.36-million-dot electronic viewfinder, and a 3.0-inch tilting touchscreen LCD, making it a versatile tool for various shooting needs. ​"),

(41, 4, 'PR201', '150.7×116.4×75.9 mm', "The Canon EOS 5D Mark IV is a full-frame DSLR that offers a robust set of features for both photographers and videographers. It houses a 30.4-megapixel CMOS sensor and the DIGIC 6+ image processor, delivering high-resolution images with excellent detail and dynamic range. The camera provides an ISO range of 100–32,000, expandable to 50–102,400, facilitating low-light shooting. Its 61-point autofocus system, with 41 cross-type points, ensures precise focusing across various scenarios. The EOS 5D Mark IV supports 4K DCI video recording at 30p and includes features like Dual Pixel CMOS AF for smooth and accurate focusing during video capture. Additional amenities include a 3.2-inch touchscreen LCD, built-in GPS, Wi-Fi, and a durable weather-sealed body, making it suitable for professional use in diverse environments."),
(42, 4, 'PR202', '158×167.6×82.6 mm', "The Canon EOS-1D X Mark III is a flagship DSLR designed for professional sports and wildlife photographers who demand speed and reliability. It features a 20.1-megapixel full-frame CMOS sensor and the DIGIC X image processor, enabling continuous shooting at up to 16 fps with the optical viewfinder and up to 20 fps in live view mode. The camera's advanced autofocus system includes 191 AF points, with 155 cross-type points, and employs deep learning technology for improved subject tracking. For videographers, the EOS-1D X Mark III offers 5.5K RAW video recording at 60p and 4K DCI at 60p, catering to high-end video production needs. Its robust magnesium alloy body is weather-sealed, ensuring durability in challenging shooting conditions."),
(43, 4, 'PR203', '146×124×78.5 mm', "The Nikon D850 is a full-frame DSLR that combines high resolution with impressive speed and versatility, making it suitable for a wide range of photographic applications. It boasts a 45.7-megapixel BSI CMOS sensor without an optical low-pass filter, delivering exceptionally detailed images. The camera's EXPEED 5 image processor allows for continuous shooting at up to 7 fps, expandable to 9 fps with the optional battery grip. Its 153-point autofocus system, with 99 cross-type sensors, ensures fast and accurate focusing. The D850 supports 4K UHD video recording at 30p and includes features like focus peaking and zebra patterns for enhanced video control. Additional highlights include a tilting 3.2-inch touchscreen LCD, dual card slots (XQD and SD), and a durable weather-sealed body, making it a reliable choice for professionals."),

(44, 4, 'PR301', '123×77×105 mm', "The Canon PowerShot G3 X is a premium superzoom compact camera that combines a large sensor with an extensive zoom range. It features a 20.2-megapixel 1-inch-type backside-illuminated CMOS sensor paired with the DIGIC 6 image processor, delivering high-quality images with excellent detail and low-light performance. The standout feature is its 25x optical zoom lens, offering a focal length range equivalent to 24–600mm, making it versatile for various shooting scenarios from wide-angle landscapes to distant subjects. The camera supports continuous shooting at up to 5.9 frames per second and records Full HD 1080p video at 60fps. Additional features include a 3.2-inch tilting touchscreen LCD, built-in Wi-Fi and NFC for easy sharing, and a weather-sealed body for durability in challenging conditions."),
(45, 4, 'PR302', '146×119×181 mm', "The Nikon Coolpix P1000 is a bridge camera renowned for its extraordinary zoom capabilities. It boasts a 16.0-megapixel backside-illuminated CMOS sensor and the EXPEED image-processing system, ensuring high-quality images. The camera's most remarkable feature is its 125x optical zoom lens, covering an equivalent focal length range of 24–3000mm, extendable to 250x Dynamic Fine Zoom (up to 6000mm equivalent), allowing users to capture subjects at incredible distances. To counteract camera shake at such long focal lengths, it incorporates a 5.0-stop Dual Detect Optical Vibration Reduction system. The P1000 also offers 4K UHD video recording, a vari-angle LCD monitor, and a range of manual controls, making it suitable for both photography enthusiasts and videographers. "),
(46, 4, 'PR303', '136.8×98.5×130.7 mm', "The Panasonic Lumix FZ1000 II is a versatile bridge camera that balances performance and portability. It features a 20.1-megapixel 1-inch-type High Sensitivity MOS sensor and a Leica DC Vario-Elmarit 16x optical zoom lens, equivalent to 25–400mm, with a maximum aperture of f/2.8–4.0. The camera supports 4K video recording at 30p and offers Panasonic's 4K Photo modes, allowing users to extract high-resolution stills from video footage. Its 5-axis hybrid image stabilization system combines optical and electronic stabilization to minimize blur. The FZ1000 II also includes a 3.0-inch free-angle touchscreen LCD, a high-resolution OLED electronic viewfinder, and a range of creative controls, catering to both photographers and videographers seeking flexibility without the need for interchangeable lenses. ​"),

(47, 4, 'PR401', '150×104.2×87.2 mm', "The Fujifilm GFX 100S is a medium format mirrorless camera that delivers exceptional image quality in a compact form. It houses a 102-megapixel 43.8 x 32.9mm Bayer array sensor with primary color filter and utilizes the X-Processor 4 image processing engine. The camera features in-body image stabilization rated up to 6 stops, aiding in handheld shooting. It supports 4K video recording and offers continuous shooting at up to 5 frames per second with continuous autofocus. The GFX 100S's compact and lightweight design makes it more portable than traditional medium format cameras, appealing to photographers who require high-resolution output without sacrificing mobility. ​"),
(48, 4, 'PR402', '147.5×113.8×91.4 mm', "The Fujifilm GFX 50S is a medium format mirrorless camera that combines high-resolution imaging with a modular design. It features a 51.4-megapixel 43.8 x 32.9mm Bayer array sensor and is powered by the X-Processor Pro image processing engine. The camera offers a range of film simulation modes, reflecting Fujifilm's heritage in color science. Its detachable electronic viewfinder and tilting LCD screen provide flexibility in composing shots. The GFX 50S supports Full HD video recording and offers a variety of exposure modes and manual controls, catering to professional photographers seeking high-quality stills with the benefits of a mirrorless system."),
(49, 4, 'PR403', '102×91×84 mm (with CFV II 50C)', "The Hasselblad 907X 50C is a medium format mirrorless camera that marries classic design with modern technology. It comprises the ultra-compact 907X camera body and the CFV II 50C digital back, which features a 50-megapixel 43.8 x 32.9mm CMOS sensor. This combination allows compatibility with a wide range of Hasselblad lenses, including XCD, HC/HCD, V System, and XPan lenses via adapters. The camera offers a unique shooting experience with its waist-level viewfinder and touch-operated rear display. Its design pays homage to Hasselblad's heritage while providing the benefits of digital imaging, appealing to photographers who appreciate both form and function."),
(50, 4, 'PR404', '148×97×70 mm', "The Hasselblad X1D II 50C is a medium format mirrorless camera that offers high-resolution imaging in a compact and ergonomic design. It features a 50-megapixel 43.8 x 32.9mm CMOS sensor and an updated electronic platform for improved responsiveness, including faster image previewing and a higher live view frame rate of 60fps. The camera boasts a high-resolution rear display and an enhanced electronic viewfinder, providing a vivid and true-to-life image viewing experience. With its intuitive interface and compatibility with Hasselblad's XCD lens lineup, the X1D II 50C is designed for photographers seeking medium format quality in a portable package."),
(51, 4, 'PR405', '156×117×123 mm', "The Pentax 645Z is a medium format DSLR that delivers exceptional image quality and rugged performance. It is equipped with a 51.4-megapixel 43.8 x 32.8mm CMOS sensor, approximately 1.7 times larger than a 35mm full-frame sensor, capturing images with remarkable detail and tonal range. The camera features a durable, weather-sealed body, making it suitable for challenging shooting environments. Its optical viewfinder provides a clear and bright view, and the tilting LCD screen aids in composing shots from various angles. The 645Z supports Full HD video recording and offers a range of exposure modes and customization options, catering to professional photographers who demand high-resolution output and reliability. ​"),
(52, 4, 'PR406', '152×135×160 mm', "The Phase One XF IQ4 is a high-end medium format camera system designed for professional photographers requiring the utmost in image quality and flexibility. It features a 151-megapixel full-frame medium format sensor, providing an unprecedented level of detail and dynamic range. The camera system offers extensive customization and automation options, facilitating a dynamic workflow tailored to individual shooting styles. Its modular design allows for integration with various lenses and accessories, making it suitable for a wide range of photographic applications, including fine art, commercial, and landscape photography. ​"),

(53, 5, 'S101', '156×115×153 mm', "The ARRI ALEXA LF is a large-format digital cinema camera that delivers exceptional image quality and dynamic range. It features a large-format 4448 x 3096 sensor, providing a unique aesthetic with natural, pleasing skin tones and a cinematic depth of field. The camera supports native 4K recording in ARRIRAW and ProRes formats and offers various recording modes, including Open Gate, 16:9, and 2.39:1 anamorphic. With a native ISO of 800 and reduced noise, the ALEXA LF is suitable for high-end film productions requiring the highest image fidelity."),
(54, 5, 'S102', '193×146×205 mm', "The Blackmagic URSA Broadcast is a versatile camera designed for both broadcast and digital film work. It features a large 6K sensor with a resolution of 6144 x 3456, providing flexibility in post-production. When using B4 lenses, the camera offers a 4K window of the sensor for Ultra HD broadcast use. The URSA Broadcast includes 12G-SDI for HD or Ultra HD camera feeds, along with standard connections for camera control, PTZ, talkback intercoms, and tally. Its design caters to the needs of broadcasters seeking digital cinema quality in a broadcast-friendly format. ​"),
(55, 5, 'S103', '191×258×433 mm', "The Canon XF705 is a professional handheld camcorder that captures 4K UHD (3840 x 2160) video at up to 60p using the efficient XF-HEVC H.265 codec, allowing for high-quality recording with manageable file sizes. It features a 1-inch CMOS sensor and dual DIGIC DV 6 processors, delivering high sensitivity and low noise for natural-looking images. The camcorder includes a 15x optical zoom lens, internal ND filters, and dual XLR audio inputs. It also offers 12G-SDI and HDMI 2.0 outputs, supporting 4K 60p output over a single cable. With its advanced features and compact design, the XF705 is well-suited for broadcast and event videography."),
(56, 5, 'S104', '342×267×160 mm', "The Panasonic AJ-PX5000G is a shoulder-mounted camcorder equipped with a 2/3-inch 2.2-megapixel 3-MOS sensor, achieving high sensitivity and excellent image quality with an S/N ratio of 62 dB. It supports AVC-ULTRA recording formats and features dual microP2 card slots, allowing for cost-effective media usage. The camcorder offers full-frame 1080/60p and 1080/50p recording, as well as 3G-SDI/HDMI output. Additional features include Dynamic Range Stretch (DRS), Chromatic Aberration Compensation (CAC), and Flash Band Compensation (FBC), enhancing image quality in various shooting conditions. ​"),
(57, 5, 'S105', '102×102×102 mm', "The RED Komodo 6K is a compact cinema camera featuring a 6K Super35 19.9MP CMOS sensor with a global shutter, capturing high-resolution footage with minimal motion artifacts. It records in REDCODE RAW to CFast 2.0 cards at speeds up to 250MB/s and includes a built-in 2.9-inch LCD for monitoring. The camera's integrated Canon RF mount offers versatility with various lenses, and its compact form factor makes it ideal for handheld and gimbal use. "),
(58, 5, 'S106', '116×153×114 mm', "The Sony FX6 is a full-frame cinema camera designed for versatility and mobility. It features a 10.2MP back-illuminated Exmor R CMOS sensor, delivering excellent low-light performance and dynamic range. The camera supports 4K recording at up to 120fps in 10-bit 4:2:2, utilizing Sony's S-Cinetone color science for cinematic imagery. Its Fast Hybrid AF system with 627 phase-detection points ensures precise autofocus, and the electronic variable ND filter allows seamless exposure adjustments."),
(59, 5, 'S107', '142.5×149×307.8 mm', "The Sony PXW-FX9 is a full-frame camcorder featuring a 6K back-illuminated Exmor R CMOS sensor, enabling oversampled 4K recording with rich detail and dynamic range. It offers Dual Base ISO for optimal performance in varying lighting conditions and incorporates Fast Hybrid AF with advanced face detection. The camera's S-Cinetone color science provides natural skin tones and cinematic color reproduction. With its modular design and extensive connectivity options, the FX9 is suitable for a wide range of professional productions."),
(60, 5, 'S108', '147×146×172 mm', "The Sony VENICE is a high-end digital cinema camera equipped with a full-frame CMOS sensor, offering 15+ stops of dynamic range and exceptional color reproduction. It supports various recording formats and frame rates, including 6K resolution, and features Dual Base ISO (500/2500) for flexibility in different lighting environments. The camera's intuitive control interface, with displays on both sides, allows for efficient on-set operation. Its modular design accommodates various production requirements, making it a preferred choice for feature films and high-end television."),

(61, 5, 'S201', '~124×140×160 mm', "The ARRI AMIRA is a versatile camera that combines exceptional image quality with an ergonomic design optimized for single-operator use. It features a Super35 CMOS sensor, delivering up to 4K UHD recording with 14+ stops of dynamic range and low noise. The camera supports high frame rates up to 200fps and offers natural skin tones and accurate color rendition. Its robust build and intuitive controls make it suitable for documentaries, commercials, and television productions. ​"),
(62, 5, 'S202', '202×209×146 mm', "The Blackmagic URSA Mini Pro 12K is a groundbreaking digital film camera featuring a 12K Super35 sensor with 14 stops of dynamic range. It supports recording at 60fps in 12K, 120fps in 8K, and up to 240fps in 4K Super 16. The camera includes an interchangeable PL mount, built-in ND filters, dual CFast and UHS-II SD card recorders, and a SuperSpeed USB-C expansion port. With its high-resolution capabilities and comprehensive feature set, the URSA Mini Pro 12K is ideal for high-end film and commercial productions."),
(63, 5, 'S203', '~180×160×250 mm', "The Grass Valley LDX 86N is a broadcast camera system that delivers native HD, 3G, and 4K images, providing high-resolution and image clarity. It offers a flexible upgrade path through GV-eLicense, allowing users to transition from HD to 4K and high-speed formats as needed. The camera's design supports various production requirements, making it suitable for live sports and studio applications. ​"),
(64, 5, 'S204', '~180×160×250 mm', "The Panasonic AK-HC5000 is an HD studio camera equipped with newly developed 2/3-type MOS sensors, delivering high sensitivity and an excellent S/N ratio. It supports superior 1080p video and 4x high-speed shooting, making it ideal for capturing fast-paced events. The camera includes features such as Dynamic Range Stretch (DRS), CineGamma, focus assist, flash band compensation, and skew reduction, enhancing image quality and usability in various production environments. ​"),
(65, 5, 'S205', '~140×100×130 mm', "The RED DSMC2 with HELIUM 8K S35 sensor is a modular cinema camera system featuring an 8K Super35mm CMOS sensor, capturing 8192 x 4320 resolution footage. It supports recording in REDCODE RAW, ProRes, and DNx formats, with high-speed recording up to 300fps in 2K. The camera's modular design allows for customization with various lens mounts, grips, and storage options, catering to the diverse needs of professional cinematographers."),

(66, 6, 'AC101', '31×18×52 cm', "The Lowepro ProTactic 450 AW II is a robust and versatile camera backpack designed for professional photographers. It features a modular design with multiple access points, including top, side, and back entry, allowing quick and easy access to gear. The bag can accommodate two pro DSLR cameras, up to eight lenses or speedlights, and a 15-inch laptop. Its ActivZone back panel provides targeted comfort and support, while the all-weather (AW) cover offers protection against the elements. The SlipLock system allows for the attachment of additional pouches and accessories, enhancing its adaptability for various shooting scenarios.​"),
(67, 6, 'AC102', '~30×20×50 cm', "The Nomatic Camera Bag is a sleek and functional backpack tailored for photographers who value organization and style. It offers customizable dividers to fit a range of camera bodies, lenses, and accessories, and includes a dedicated laptop compartment. The bag is constructed with durable, water-resistant materials, ensuring gear protection in diverse environments. Its ergonomic design includes padded shoulder straps and a breathable back panel for comfortable carrying during extended shoots.​"),
(68, 6, 'AC103', '~30×20×15 cm', "Ona's The Bowery is a stylish and compact camera bag crafted from premium materials like full-grain leather or waxed canvas. It accommodates a camera and up to two small lenses, making it ideal for minimalist photographers. The bag features five exterior pockets for small accessories and a removable shoulder strap, allowing it to function as a standalone camera bag or an insert within a larger bag. Its timeless design ensures it complements both casual and professional settings.​"),

(69, 6, 'AC201', '~56×38×21 mm', "The Canon LP-E6N is a high-capacity lithium-ion battery pack compatible with various Canon DSLR and mirrorless cameras. It offers a capacity of 1865mAh, providing extended shooting times. The battery supports in-camera charging with compatible models and features a built-in microchip for accurate power level communication with the camera.​"),
(70, 6, 'AC202', '~47×32×15 mm', "The Fujifilm NP-W126S is a rechargeable lithium-ion battery designed for select Fujifilm X-series cameras. It delivers improved heat management and performance over its predecessor, ensuring reliable power during continuous shooting and video recording. The battery has a capacity of 1260mAh, supporting extended shooting sessions.​"),
(71, 6, 'AC203', '~35×30×12 mm', "The GoPro Enduro battery is an enhanced lithium-ion battery compatible with GoPro Hero 9, 10, and 11 cameras. With a capacity of 1720mAh, it offers improved cold-weather performance and extends recording times across various temperatures. The Enduro battery is ideal for capturing high-resolution video and time-lapse footage in challenging conditions.​"),

(72, 6, 'AC301', '~68×61×28 mm', "The Anker PowerPort Atom PD 2 is a compact dual-port wall charger equipped with Power Delivery technology. It delivers up to 60W of power, allowing for fast charging of USB-C devices, including laptops, tablets, and smartphones. Its lightweight design makes it a convenient travel companion for photographers needing to charge multiple devices efficiently.​"),
(73, 6, 'AC302', '~95×70×35 mm', "The Nikon MH-25a is a dedicated battery charger for Nikon's EN-EL15 series lithium-ion batteries. It provides a reliable and efficient charging solution, featuring an LED indicator to display charging status. The charger is compatible with various Nikon DSLR and mirrorless camera models.​"),
(74, 6, 'AC303', '~95×70×35 mm', "The Canon LC-E6E is an AC battery charger designed for Canon's LP-E6 series batteries. It offers a straightforward charging process with an LED indicator to monitor progress. The charger is compatible with a range of Canon EOS cameras, ensuring consistent power availability for extended shooting sessions.​"), -- _2

(75, 6, 'AC401', '~145×111×85 mm', "The Canon BG-E20 is a battery grip designed for the Canon EOS 5D Mark IV DSLR camera. It accommodates two LP-E6N batteries, effectively doubling the camera's battery life. The grip provides enhanced ergonomics for vertical shooting, featuring duplicate controls for shutter release, main dial, and autofocus. Its durable construction ensures reliable performance in various shooting conditions.​"), -- _2
(76, 6, 'AC402', '~135×50×100 mm', "The Fujifilm VPB-XT2 is a vertical power booster grip compatible with the Fujifilm X-T2 mirrorless camera. It holds two additional NP-W126S batteries, extending shooting time and enabling high-speed continuous shooting. The grip includes a shutter release button, command dials, and function buttons for improved handling during vertical shooting.​"),
(77, 6, 'AC403', '~289×207×65 mm', "The Godox PB960 is a high-capacity external power pack designed to provide extended power to compatible flash units. It features dual output ports, allowing simultaneous charging of two flashes, and offers fast recycling times to support rapid shooting. The PB960 is equipped with a shoulder strap for portability, making it suitable for on-location photography.​"), -- _2

(78, 6, 'AC501', ' Varies by model (e.g., 24" x 24")', "The Fotodiox Pro Softbox is a portable lighting modifier designed for speedlite flashes. It features a collapsible design for easy transport and setup, and its reflective interior and diffusion panel produce soft, even lighting. The softbox is compatible with various flash brands, making it a versatile tool for portrait and product photography."),
(79, 6, 'AC502', '51×51×51 mm', "The Lume Cube 2.0 is a compact, powerful LED light designed for photographers and videographers. It offers adjustable brightness and color temperature settings, and its durable, waterproof construction allows for use in diverse environments. The light can be mounted on cameras, drones, or tripods, providing versatile lighting solutions for creative projects."),
(80, 6, 'AC503', '~130×100×100 mm', "The MagMod MagBounce is a flash modifier that attaches magnetically to compatible speedlites. It features a white, semi-spherical design that diffuses light to create soft, natural illumination. The MagBounce is lightweight and compact, making it an ideal accessory for on-the-go portrait and event photography.​"), -- _2

(81, 6, 'AC601', '35mm roll film', "Fujifilm Velvia 50 is a professional-grade color reversal film known for its ultra-fine grain and vibrant color reproduction. With an ISO rating of 50, it offers high saturation and contrast, making it ideal for landscape and nature photography. The film's sharpness and color fidelity have made it a favorite among film enthusiasts.​"),
(82, 6, 'AC602', '8.8×10.7 cm', "The Impossible Project PX 680 Color Film is an instant film designed for use with Polaroid 600-type cameras. It produces images with rich colors and a classic analog aesthetic. The film develops within 10-15 minutes and requires proper shielding from light during the initial development phase to ensure optimal results.​"),
(83, 6, 'AC603', '35mm roll film', "Kodak Portra 400 is a professional-grade color negative film renowned for its fine grain, natural skin tones, and wide exposure latitude. With an ISO rating of 400, it performs well in various lighting conditions, making it a versatile choice for portrait, wedding, and fashion photography.​"), 
(84, 6, 'AC604', '107×88 mm', "Polaroid Originals 600 Film is an instant film compatible with vintage Polaroid 600 cameras. It produces square-format images with a distinctive analog charm. The film develops in about 10-15 minutes and is available in various frame styles and color options, catering to creative preferences.​"), 

(85, 6, 'AC701', '103.2×117.3 mm', "The Canon RF 85mm f/1.2L USM is a premium portrait lens designed for Canon's RF-mount mirrorless cameras. It features a fast f/1.2 aperture for exceptional low-light performance and shallow depth of field, producing beautiful bokeh. The lens incorporates Blue Spectrum Refractive optics to minimize chromatic aberrations, ensuring sharp, high-contrast images.​"),
(86, 6, 'AC702', '88.5×202.5 mm', "The Nikon AF-S Nikkor 70-200mm f/2.8E FL ED VR is a professional telephoto zoom lens known for its versatility and image quality. It features a constant f/2.8 aperture, fluorite and ED glass elements for reduced chromatic aberration, and Nikon's Vibration Reduction (VR) technology for image stabilization. The lens is ideal for sports, wildlife, and portrait photography.​"),
(87, 6, 'AC703', '88×200 mm', "The Sony FE 70-200mm f/2.8 GM OSS is a flagship telephoto zoom lens designed for Sony's full-frame E-mount cameras. It features a constant f/2.8 aperture, providing excellent low-light performance and depth-of-field control. The lens incorporates advanced optics, including one XA element, two aspherical elements, four ED elements, and two Super ED elements, ensuring exceptional sharpness and minimal aberrations across the zoom range. Its 11-blade circular aperture contributes to smooth, pleasing bokeh. The built-in Optical SteadyShot image stabilization minimizes camera shake, making it ideal for handheld shooting. Additionally, the lens offers a minimum focus distance of 0.96 meters, allowing for close-up shots with impressive detail. "),

(88, 6, 'AC801', '~21×2.2 cm', "The Deity V-Mic D3 Pro is a versatile on-camera shotgun microphone designed for videographers and content creators. It boasts a stepless analog gain knob, allowing precise control over audio levels without the need for external mixers. The microphone features a supercardioid pickup pattern, effectively isolating the subject's voice from background noise. With its auto-adjusting Smart 3.5mm TRRS output, the D3 Pro is compatible with a wide range of devices, including DSLRs, smartphones, and recorders. Its built-in rechargeable battery offers up to 51 hours of runtime, ensuring reliability during extended shoots. ​"), -- _2
(89, 6, 'AC802', '44×45.3×18.3 mm', "The Rode Wireless GO II is an ultra-compact dual-channel wireless microphone system suitable for various content creation applications. It includes two transmitters with built-in microphones and a single receiver, facilitating simultaneous recording from two sources. The system offers onboard recording capabilities, a safety channel to prevent audio clipping, and an extended range of up to 200 meters (line of sight). Its universal compatibility with cameras, mobile devices, and computers makes it a flexible solution for filmmakers, journalists, and vloggers. ​"), -- _2
(90, 6, 'AC803', '~82×64×24 mm (transmitter)', "The Sennheiser EW 112P G4 is a professional-grade wireless lavalier microphone system designed for broadcast-quality sound in interviews and video productions. It features a robust all-in-one system with easy setup and operation. The system offers a range of up to 100 meters (330 feet) and up to 8 hours of operation time. Its flexible wireless synchronization between transmitter and receiver via infrared ensures reliable performance."), -- _2

(91, 6, 'AC901', 'Adjustable fit', "The Cotton Carrier Camera Harness is designed to distribute the weight of the camera evenly across the shoulders and back, reducing neck and shoulder strain during extended shooting sessions. It features adjustable straps and buckles for a customizable fit, ensuring maximum comfort and security. The harness system allows photographers to keep their cameras readily accessible while maintaining hands-free convenience."),
(92, 6, 'AC902', 'Adjustable 120–130 cm', "The Hard Graft Camera Strap combines functionality with elegant design. Crafted from premium materials, it features two contrasting leathers that work in harmony, providing both durability and aesthetic appeal. The strap includes metal split rings for secure attachment to most cameras and offers an adjustable length for personalized comfort."),
(93, 6, 'AC903', 'Large', "The HoldFast Gear MoneyMaker is a dual-camera strap system made from high-quality bridle leather sourced from U.S. native steer hides. It features anchored stainless steel D-rings and hardware, ensuring durability and rust resistance. The design allows photographers to carry two cameras simultaneously, providing quick access and versatility during shoots. Safety straps add an extra layer of security, making it an essential tool for modern photographers. "),

(94, 6, 'AC1001', '122×98×70 mm', "The Edelkrone Focus One V2 is a precision follow focus unit designed to provide smooth and accurate focus adjustments during video recording. It features an industry-standard 0.8 MOD drive gear and includes A/B hard stops for precise focus movements. The unit's compact design and compatibility with various camera rigs make it a valuable tool for filmmakers seeking enhanced control over focus transitions."),
(95, 6, 'AC1002', '147.4×203.6×372.8 mm', "The FeiyuTech AK2000C is a lightweight 3-axis handheld gimbal stabilizer designed for mirrorless cameras. Weighing only 1078g, it supports a payload capacity of up to 2.2kg. The gimbal features a magic foldable quick-release plate, three-axis motor lock, and an intuitive touchscreen interface. Its aluminum alloy construction ensures durability, while its compact design enhances portability for on-the-go shooting. ​"),

(96, 6, 'AC1101', '2.13×1.73×0.04 inches', "CFExpress Type B cards, such as the SanDisk Extreme Pro, offer exceptional performance for high-resolution video and burst photography. With read speeds up to 1700MB/s and write speeds up to 1400MB/s, these cards ensure low latency during high-speed recording and enhance workflow efficiency. They are ideal for capturing smooth, RAW 4K video with sustainable performance. "), -- _2
(97, 6, 'AC1102', 'Standard SD card size', "The Lexar Professional 2000x SD UHS-II card delivers high-speed performance with read transfer speeds up to 300MB/s. It leverages UHS-II technology (UHS Speed Class 3 (U3)) for rapid data transfer, making it suitable for capturing high-quality photos and extended lengths of Full-HD and cinema-quality 8K video."), -- _2
(98, 6, 'AC1103', 'Standard SD card size', "The Sony SF-G Tough Series SD UHS-II cards are designed for durability and high performance. They feature a ribless and switchless design, enhancing reliability and minimizing risks of breakage. With a high level (IP68) of dust and water proofing, these cards offer write speeds up to 299 MB/s, making them ideal for burst and high-resolution imaging. "), -- _2

(99, 6, 'AC1201', 'Varies by model', "The Benro S6 Video Tripod Kit is a professional-grade tripod designed for video production. It features a 75mm metal bowl for leveling the video head and offers 6 steps of counterbalance to properly balance camera rigs. With a weight capacity of 13.2lb (6kg), it supports both large and small cameras. The flat base versatility allows it to be used on other flat surfaces with its 3/8”-16 mounting thread, such as sliders and jibs. ​"),
(100, 6, 'AC1202', 'Folded: 42.5 cm; Extended: 153 cm', "The Gitzo GT1545T Series 1 Traveler is an ultra-compact, 4-section carbon fiber tripod designed for photographers on the move. Its 180° leg folding system enables the legs to reverse-fold around the center column, allowing it to fold down to 42.5 cm. Weighing only 1.055 Kg, it extends to a height of 153 cm and holds up to 10 kg of gear. The tripod features Carbon eXact tubing for superior strength and stiffness and includes a shoulder strap for comfortable carrying. ​"),
(101, 6, 'AC1203', '8.5×11×38 cm', "The Joby GorillaPod Video Pro 5K is a flexible tripod designed for professional video equipment. It features durable aluminum construction and can support up to 5kg of gear. The tripod's flexible legs allow it to wrap around various objects, providing stability on uneven surfaces. Its compact design makes it an excellent choice for vloggers and filmmakers seeking portability without compromising on support.​");




CREATE TABLE IF NOT EXISTS CartTable (
  Cart_ID INT PRIMARY KEY AUTO_INCREMENT COMMENT 'Unique identifier for the cart entry',
  User_ID INT NOT NULL COMMENT 'Foreign key linking to the user',
  Product_ID VARCHAR(8) NOT NULL COMMENT 'Foreign key linking to the product (ensure type matches ProductTable)',
  Quantity INT NOT NULL DEFAULT 1 COMMENT 'Quantity of the product in the cart',
  Added_Date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When the item was added/updated',

  -- Ensure a user has only one entry per product (update quantity instead)
  UNIQUE KEY uq_user_product (User_ID, Product_ID),

  -- Foreign Keys with Cascade options (adjust ON DELETE as needed)
  FOREIGN KEY (User_ID) REFERENCES UserTable (User_ID) ON DELETE CASCADE,
  FOREIGN KEY (Product_ID) REFERENCES ProductTable (Product_ID) ON DELETE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Shopping Cart Items';


-- Make sure you are using the correct database
USE ABC_DB;

-- --------------------------------------------------------
-- Table structure for table `Orders`
-- Stores one record per complete order (header information)
-- --------------------------------------------------------

CREATE TABLE IF NOT EXISTS Orders (
    OrderID INT AUTO_INCREMENT PRIMARY KEY COMMENT 'Unique identifier for the order',
    User_ID INT NOT NULL COMMENT 'Foreign key linking to the user who placed the order',
    OrderDate DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Timestamp when the order was placed',
    TotalAmount DECIMAL(10, 2) NOT NULL COMMENT 'Total cost of the order',
    ShipName VARCHAR(100) NOT NULL COMMENT 'Recipient full name for shipping',
    ShipAddress VARCHAR(255) NOT NULL COMMENT 'Recipient street address for shipping',
    ShipCity VARCHAR(50) NOT NULL COMMENT 'Recipient city for shipping',
    ShipState VARCHAR(50) NOT NULL COMMENT 'Recipient state/province for shipping',
    ShipZip VARCHAR(20) NOT NULL COMMENT 'Recipient zip/postal code for shipping',
    ShipCountry VARCHAR(50) NOT NULL COMMENT 'Recipient country for shipping',
    OrderStatus VARCHAR(50) NOT NULL DEFAULT 'Processing' COMMENT 'Current status of the order (e.g., Processing, Shipped, Delivered, Cancelled)',
    PaymentMethod VARCHAR(50) NOT NULL COMMENT 'Payment method used for the order',

    -- Foreign Key constraint to link to UserTable
    -- Changed ON DELETE SET NULL to ON DELETE RESTRICT because Orders.User_ID is NOT NULL
    FOREIGN KEY (User_ID) REFERENCES UserTable (User_ID)
        ON DELETE RESTRICT  -- Prevents deleting a user if they have orders
        ON UPDATE CASCADE   -- If User_ID in UserTable changes (unlikely for PK), update it here

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Stores main order header information';


-- --------------------------------------------------------
-- Table structure for table `OrderItems`
-- Stores individual product lines belonging to an order
-- --------------------------------------------------------

CREATE TABLE IF NOT EXISTS OrderItems (
    OrderItemID INT AUTO_INCREMENT PRIMARY KEY COMMENT 'Unique identifier for the order item line',
    OrderID INT NOT NULL COMMENT 'Foreign key linking to the Orders table',
    ProductID VARCHAR(8) NOT NULL COMMENT 'Foreign key linking to the product (Matches ProductTable Product_ID type)',
    Quantity INT NOT NULL COMMENT 'Quantity of this specific product ordered',
    PricePerItem DECIMAL(10, 2) NOT NULL COMMENT 'Price of the product at the time the order was placed',

    -- Foreign Key constraint to link to Orders table
    -- ON DELETE CASCADE: If the main order is deleted, delete all its associated items.
    FOREIGN KEY (OrderID) REFERENCES Orders (OrderID) ON DELETE CASCADE ON UPDATE CASCADE,

    -- Foreign Key constraint to link to ProductTable
    -- ON DELETE RESTRICT: Prevent deleting a product if it exists in any completed order item.
    -- Change to SET NULL if you want to keep the order item record but remove the link if product deleted (requires ProductID to allow NULL).
    FOREIGN KEY (ProductID) REFERENCES ProductTable (Product_ID) ON DELETE RESTRICT ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Stores individual items within each order';

CREATE TABLE IF NOT EXISTS ContactMessages (
    MessageID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL COMMENT 'FK to UserTable',
    UserEmail VARCHAR(100) NOT NULL COMMENT 'User email at time of submission',
    Subject VARCHAR(255) NOT NULL,
    Message TEXT NOT NULL,
    SubmittedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Status VARCHAR(50) NOT NULL DEFAULT 'New' COMMENT 'e.g., New, Read, Responded, Closed',
    AdminNotes TEXT NULL COMMENT 'Optional notes from admin',

    -- Add foreign key if desired (recommended)
    FOREIGN KEY (UserID) REFERENCES UserTable(User_ID) ON DELETE CASCADE -- Or SET NULL? Decide based on requirements

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Stores messages sent by users via contact form';

-- Ensure AdminTable exists and uses InnoDB engine before running this.

CREATE TABLE IF NOT EXISTS AdminActivityLog (
    LogID INT AUTO_INCREMENT PRIMARY KEY,
    -- Changed AdminID to allow NULL to match ON DELETE SET NULL rule
    AdminID INT NULL COMMENT 'FK to AdminTable',
    ActionType VARCHAR(100) NOT NULL COMMENT 'e.g., Product Added, User Updated, Order Status Changed',
    RelatedRecordID VARCHAR(255) NULL COMMENT 'ID of the affected record (e.g., Product_ID, User_ID, OrderID)',
    RecordType VARCHAR(50) NULL COMMENT 'Type of record affected (e.g., Product, User, Order)',
    Description TEXT NULL COMMENT 'More details about the action',
    Timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    -- Foreign Key constraint:
    -- Links AdminActivityLog.AdminID to AdminTable.Admin_ID
    CONSTRAINT fk_activity_admin
        FOREIGN KEY (AdminID)
        REFERENCES AdminTable(Admin_ID) -- Correctly references Admin_ID with underscore
        ON DELETE SET NULL -- Action to take if the referenced Admin is deleted
        ON UPDATE CASCADE -- Action to take if the referenced Admin_ID is updated (less common for PKs)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Tracks actions performed by administrators';

-- Optional: Add indexes for potentially frequently queried columns
-- CREATE INDEX idx_adminactivitylog_adminid ON AdminActivityLog (AdminID);
-- CREATE INDEX idx_adminactivitylog_timestamp ON AdminActivityLog (Timestamp);
-- CREATE INDEX idx_adminactivitylog_actiontype ON AdminActivityLog (ActionType);

-- 1. Suppliers Table (Assuming enhancements to your basic SupplierTable)
--    If your SupplierTable only has ID/Name, you'll need to ALTER it or create a new one.
CREATE TABLE IF NOT EXISTS Suppliers ( -- Using a more descriptive name than SupplierTable
    SupplierID INT AUTO_INCREMENT PRIMARY KEY,
    SupplierName VARCHAR(100) NOT NULL UNIQUE,
    ContactPerson VARCHAR(100) NULL,
    Email VARCHAR(100) NULL,
    Phone VARCHAR(50) NULL,
    Address TEXT NULL,
    IsActive BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 2. PurchaseOrders Table (Header info) - NEW TABLE NEEDED
CREATE TABLE IF NOT EXISTS PurchaseOrders (
    PurchaseOrderID INT AUTO_INCREMENT PRIMARY KEY,
    SupplierID INT NOT NULL COMMENT 'FK to Suppliers table',
    AdminID INT NOT NULL COMMENT 'FK to AdminTable (Admin_ID)',
    OrderDate DATETIME DEFAULT CURRENT_TIMESTAMP,
    ExpectedDeliveryDate DATE NULL,
    Status VARCHAR(50) DEFAULT 'Pending' COMMENT 'e.g., Pending, Ordered, Received, Cancelled',
    TotalCost DECIMAL(12, 2) NULL DEFAULT 0.00 COMMENT 'Calculated from items',
    Notes TEXT NULL,
    FOREIGN KEY (SupplierID) REFERENCES Suppliers(SupplierID) ON DELETE RESTRICT, -- Use Suppliers or SupplierTable depending on your actual name
    FOREIGN KEY (AdminID) REFERENCES AdminTable(Admin_ID) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3. PurchaseOrderItems Table (Line items for each PO) - NEW TABLE NEEDED
CREATE TABLE IF NOT EXISTS PurchaseOrderItems (
    POItemID INT AUTO_INCREMENT PRIMARY KEY,
    PurchaseOrderID INT NOT NULL,
    ProductID VARCHAR(8) NOT NULL COMMENT 'FK to ProductTable',
    QuantityOrdered INT NOT NULL,
    CostPerItem DECIMAL(10, 2) NOT NULL COMMENT 'Cost from supplier for this item',
    QuantityReceived INT NULL DEFAULT 0,
    FOREIGN KEY (PurchaseOrderID) REFERENCES PurchaseOrders(PurchaseOrderID) ON DELETE CASCADE,
    FOREIGN KEY (ProductID) REFERENCES ProductTable(Product_ID) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Ensure your ProductTable has Product_ID VARCHAR(8) and Product_name
-- Ensure your AdminTable has Admin_ID INT PK
