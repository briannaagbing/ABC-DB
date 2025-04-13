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

('A101', 1, 'Insta360 X3 Pocket 360 Action Camera', 24990),
('A102', 1, 'GoPro Max 360', 27990),
('A103', 1, 'Ricoh THETA X 360 Degree Spherical Camera', 42990),

('A201', 1, 'AKASO V50 Pro', 7990),
('A202', 1, 'Insta360 Ace Pro 2', 28990),
('A203', 1, 'DJI Osmo Action 4', 23990),
('A204', 1, 'DJI OSMO Action 5 Pro', 25990),
('A205', 1, 'DJI OSMO Pocket 3', 34990),
('A206', 1, 'SJCAM SJ8 Pro', 10490),
('A207', 1, 'GoPro HERO 13 Black', 28990),

('A301', 1, 'Autel Robotics Evo Lite+', 75990),
('A302', 1, 'Autel Robotics Evo Nano+', 43990),
('A303', 1, 'DJI Air 3', 56990),
('A304', 1, 'DJI Mini 4 Pro', 45990),
('A305', 1, 'DJI Avata 2', 57990),
('A306', 1, 'HoverAir X1 Pro', 18990),
('A307', 1, 'Ryze Tello', 5990),
('A308', 1, 'DJI Neo', 32990),
('A309', 1, 'DJI Mavic 3 Pro', 87990),
('A310', 1, 'DJI Flip', 24990),

('D101', 2, 'Canon PowerShot V1', 30990),
('D102', 2, 'Fujifilm X100VI', 67990),
('D103', 2, 'Fujifilm X-T50', 57990),
('D104', 2, 'Kodak Ektar H35N', 8990),
('D105', 2, 'Kodak Pixpro FZ55', 7990),
('D106', 2, 'Leica Q3', 299990),
('D107', 2, 'Panasonic Lumix TZ99 / ZS99', 25990),
('D108', 2, 'Ricoh GR IIIx', 49990),
('D109', 2, 'Sony Cyber-shot DSC-RX100 VII', 64990),
('D110', 2, 'Sony ZV-1F', 34990),

('D201', 2, 'Fujifilm FinePix XP140', 11990),
('D202', 2, 'Leica X-U (Typ 113)', 159990),
('D203', 2, 'Nikon Coolpix W300', 18990),
('D204', 2, 'OM System Tough TG-7', 22990),
('D205', 2, 'Panasonic Lumix TS7/ FT7', 19990),
('D206', 2, 'Ricoh WG-80', 16990),

('F101', 3, 'Fujifilm QuickSnap Flash 400', 799),
('F102', 3, 'Ilford HP5 Plus Single Use Camera', 999),
('F103', 3, 'Kodak FunSaver 35mm Single Use Camera', 899),

('F201', 3, 'AgfaPhoto LeBox 400 Flash Camera', 699),
('F202', 3, 'Lomography Simple Use Reloadable Camera', 1590),

('F301', 3, 'Mini 12', 3990),
('F302', 3, 'Mini Evo', 7990),
('F303', 3, 'Mini LiPlay', 6990),
('F304', 3, 'Polaroid Go', 4990),
('F305', 3, 'Polaroid Now+', 6990),
('F306', 3, 'Polaroid OneStep 2', 5990),
('F307', 3, 'Polaroid Originals OneStep 2 VF', 5990),
('F308', 3, 'Polaroid Snap', 6490),

('PR101', 4, 'Canon EOS R6', 159990),
('PR102', 4, 'Fujifilm X-T4', 89990),
('PR103', 4, 'Nikon Z6 II', 114990),
('PR104', 4, 'Olympus OM-D E-M1 Mark III', 99990),
('PR105', 4, 'Panasonic Lumix GH5', 79990),
('PR106', 4, 'Sony Alpha a6400', 52990),
('PR107', 4, 'Sony Alpha a7 III', 99990),

('PR201', 4, 'Canon EOS 5D Mark IV', 139990),
('PR202', 4, 'Canon EOS 90D', 79990),
('PR203', 4, 'Canon EOS Rebel T7i (EOS 800D)', 45990),
('PR204', 4, 'Canon EOS-1D X Mark III', 349990),
('PR205', 4, 'Nikon D3500', 29990),
('PR206', 4, 'Nikon D7500', 69990),
('PR207', 4, 'Nikon D850', 149990),

('PR301', 4, 'Canon PowerShot G3 X', 59990),
('PR302', 4, 'Canon PowerShot SX70 HS', 39990),
('PR303', 4, 'Fujifilm FinePix S1', 28990),
('PR304', 4, 'Nikon Coolpix P1000', 49990),
('PR305', 4, 'Panasonic Lumix FZ1000 II', 39990),
('PR306', 4, 'Panasonic Lumix FZ80', 19990),
('PR307', 4, 'Sony Cyber-shot DSC-HX400V', 34990),

('PR401', 4, 'Fujifilm GFX 100S', 349990),
('PR402', 4, 'Fujifilm GFX50S', 249990),
('PR403', 4, 'Hasselblad 907X 50C', 599990),
('PR404', 4, 'Hasselblad X1D II 50C', 499990),
('PR405', 4, 'Mamiya RZ67 Pro II', 189990),
('PR406', 4, 'Pentax 645Z', 299990),
('PR407', 4, 'Phase One XF IQ4', 799990),

('S101', 5, 'Arri Alexa LF', 8000000), 
('S102', 5, 'Blackmagic URSA Broadcast', 168000), 
('S103', 5, 'Canon XF705', 308000), 
('S104', 5, 'Panasonic AJ-PX5000G', 392000), 
('S105', 5, 'RED Komodo 6K', 364000), 
('S106', 5, 'Sony FX6', 308000), 
('S107', 5, 'Sony HXC-FB80', 224000), 
('S108', 5, 'Sony PXW-FX9', 336000), 
('S109', 5, 'Sony VENICE', 1960000), 

('S201', 5, 'ARRI AMIRA', 2352000), 
('S202', 5, 'Blackmagic Design Pocket Cinema Camera 6K Pro', 140000), 
('S203', 5, 'Blackmagic URSA Mini Pro 12K', 336000), 
('S204', 5, 'Grass Valley LDX 86N', 1232000), 
('S205', 5, 'JVC GY-HM250', 140000), 
('S206', 5, 'Panasonic AK-HC5000', 728000), 
('S207', 5, 'Panasonic Lumix BGH1', 112000), 
('S208', 5, 'RED DSMC2 HELIUM 8K S35', 1008000), 
('S209', 5, 'Sony FX6', 308000),
    
('AC101', 6, 'Lowepro ProTactic 450 AW II', 10080), 
('AC102', 6, 'Manfrotto Messenger', 6720), 
('AC103', 6, 'Manfrotto Pro Light Camera Backpack', 6720), 
('AC104', 6, 'Nomatic Camera Bag', 8400), 
('AC105', 6, 'Ona The Bowery', 7200), 
    
('AC201', 6, 'Anton Bauer Dionic 90', 5040), 
('AC202', 6, 'Blackmagic Design LP-E6', 2240), 
('AC203', 6, 'Canon LP-E6N', 2240), 
('AC204', 6, 'Fujifilm NP-W126S', 1120), 
('AC205', 6, 'GoPro Hero 9/10/11 Batteries (Enduro)', 1120), 
    
('AC301', 6, 'Anker PowerPort ATOM PD 2', 2240), 
('AC302', 6, 'Nikon MH-25a', 1120), 
('AC303', 6, 'Canon LC-E6E', 1120), 
    
('AC401', 6, 'Canon BG-E20 Battery Grip', 8400), 
('AC402', 6, 'Fujifilm VPB-XT2 Vertical Power Booster Grip', 8400), 
('AC403', 6, 'Godox PB960 Power Pack', 9600), 
    
('AC501', 6, 'Fotodiox Pro Softbox for Speedlite', 3360), 
('AC502', 6, 'Gary Fong Lightsphere', 2240), 
('AC503', 6, 'Lastolite Ezybox Hotshoe', 2400), 
('AC504', 6, 'Lume Cube 2.0 Flash Extension', 3600), 
('AC505', 6, 'MagMod MagBounce', 2240), 
    
('AC601', 6, 'AgfaPhoto Vista Plus 200', 1120), 
('AC602', 6, 'Cinestill 800T', 2240), 
('AC603', 6, 'Fujifilm Instax Mini Film', 1120), 
('AC604', 6, 'Fujifilm Instax Glossy Film', 1120), 
('AC605', 6, 'Fujifilm Velvia 50', 1600), 
('AC606', 6, 'Ilford Delta 3200', 1600), 
('AC607', 6, 'Ilford HP5 Plus 400', 1440), 
('AC608', 6, 'Impossible Project PX 680 Color Film', 2240), 
('AC609', 6, 'Kodak Ektart 100', 1440), 
('AC610', 6, 'Kodak Portra 400', 1600), 
('AC611', 6, 'Lomography Color Negative 800', 1600), 
('AC612', 6, 'Polaroid Originals 600 Film', 1440), 
    
('AC701', 6, 'Canon EF 100mm f/2.8L Macro IS USM', 56000), 
('AC702', 6, 'Canon RF 70-200mm f/2.8L IS USM', 168000), 
('AC703', 6, 'Canon RF 85mm f/1.2L USM', 224000), 
('AC704', 6, 'Nikon AF DX Fisheye-Nikkor 10.5mm f/2.8G ED', 56000), 
('AC705', 6, 'Nikon AF-S Nikkor 70-200mm f/2.8E FL ED VR', 224000), 
('AC706', 6, 'Nikon AF-S VR Micro-Nikkor 105mm f/2.8G IF-ED', 168000), 
('AC707', 6, 'Nikon PC-E Micro Nikkor 45mm f/2.8D ED', 112000), 
('AC708', 6, 'Sony FE 70-200mm f/2.8 GM OSS', 224000), 
('AC709', 6, 'Sony FE 85mm f/1.4 GM', 168000), 
('AC710', 6, 'Sony FE 90mm f/2.8 Macro G OSS', 168000), 
    
('AC801', 6, 'Audio-Technica ATR3350xiS', 3600), 
('AC802', 6, 'Deity V-Mic D3 Pro', 8400), 
('AC803', 6, 'Rode VideoMic Pro+', 11200), 
('AC804', 6, 'Rode Wireless GO II', 16800), 
('AC805', 6, 'Sennheiser AVX-ME2 Wireless Microphone System', 28000), 
('AC806', 6, 'Sennheiser EW 112P G4 Wireless Lavalier Microphone System', 32000), 
    
('AC901', 6, 'BlackRapid Breathe Curve Camera Strap', 3360), 
('AC902', 6, 'Cotton Carrier Camera Harness', 7200), 
('AC903', 6, 'Hard Graft Camera Strap', 8400), 
('AC904', 6, 'HoldFast Gear MoneyMaker Dual Camera Strap', 16800), 
('AC905', 6, 'OP/TECH USA Wrist Strap', 1600), 
    
('AC1001', 6, 'DJI Ronin 2', 280000), 
('AC1002', 6, 'DJI Ronin-S', 56000), 
('AC1003', 6, 'DJI Zenmuse X5S', 168000), 
('AC1004', 6, 'Edelkrone Focus One V2 & Camera Stabilizer', 84000), 
('AC1005', 6, 'FeiyuTech AK2000C', 28000), 
    
('AC1101', 6, 'AC1001, CFExpress Type B (ProGrade Digital, SanDisk Extreme)', 16800), 
('AC1102', 6, 'Kingston Canvas React Plus SD UHS-II', 8400), 
('AC1103', 6, 'Lexar Professional 2000x SD UHS-II', 9600), 
('AC1104', 6, 'SanDisk Extreme Pro SD UHS-I', 7200), 
('AC1105', 6, 'Sony SF-G Tough Series SD UHS-II', 14400), 
    
('AC1201', 6, 'Benro Mach3 TMA38CL', 28000), 
('AC1202', 6, 'Benro S6 Video Tripod Kit', 28000), 
('AC1203', 6, 'Gitzo GT1545T Series 1 Traveler', 56000), 
('AC1204', 6, 'Joby GorillaPod 3K Kit', 7200), 
('AC1205', 6, 'Joby GorillaPod Video Pro 5K', 10080);

SELECT COUNT(*) AS TotalProducts
FROM ProductTable;



