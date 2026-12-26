-- MedKey schema for InfinityFree. Select your database in phpMyAdmin FIRST, then Import this file.
-- Patient IDs look like M1234 / F1234, doctor IDs look like D1234.

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS organ_requests, organ_donations, family_requests, accounts, app_users, activity_log, vaccines, allergies, family_of, receives,
  donates, reviews, consults, online_consultancy, employs, equipment, ambulances, pharmacies, hospitals, doctors, users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (                       -- patients
  user_id      CHAR(5) PRIMARY KEY,
  name         VARCHAR(100) NOT NULL,
  gender       ENUM('Male','Female') NOT NULL,
  blood_group  ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NULL,
  risk_warning VARCHAR(255) NULL,
  med_history  TEXT NULL,
  dob          DATE NULL
) ENGINE=InnoDB;

CREATE TABLE doctors (
  did            CHAR(5) PRIMARY KEY,
  name           VARCHAR(100) NOT NULL,
  specialization VARCHAR(100) NULL
) ENGINE=InnoDB;

CREATE TABLE hospitals (
  hid  INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE pharmacies (
  pid          INT AUTO_INCREMENT PRIMARY KEY,
  online_store TINYINT(1) NOT NULL DEFAULT 0,
  inventory    INT NOT NULL DEFAULT 0,
  hid          INT NULL,
  FOREIGN KEY (hid) REFERENCES hospitals(hid) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE ambulances (
  aid            INT AUTO_INCREMENT PRIMARY KEY,
  availability   TINYINT(1) NOT NULL DEFAULT 1,
  location       VARCHAR(150) NULL,
  emergency_type VARCHAR(100) NULL,
  user_id        CHAR(5) NULL,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE equipment (
  eqid         INT AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(100) NOT NULL,
  status       VARCHAR(50) NOT NULL DEFAULT 'Working',
  hid          INT NULL,
  lost_service TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (hid) REFERENCES hospitals(hid) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE online_consultancy (
  oid          INT AUTO_INCREMENT PRIMARY KEY,
  urgency      ENUM('Low','Medium','High','Critical') NOT NULL DEFAULT 'Low',
  issue        TEXT NULL,
  availability TINYINT(1) NOT NULL DEFAULT 1,
  user_id      CHAR(5) NOT NULL,
  did          CHAR(5) NOT NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE,
  FOREIGN KEY (did)     REFERENCES doctors(did)   ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE employs (
  hid INT NOT NULL,
  did CHAR(5) NOT NULL,
  PRIMARY KEY (hid, did),
  FOREIGN KEY (hid) REFERENCES hospitals(hid) ON DELETE CASCADE ON UPDATE CASCADE,
  FOREIGN KEY (did) REFERENCES doctors(did)   ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE consults (
  user_id        CHAR(5) NOT NULL,
  did            CHAR(5) NOT NULL,
  diagnosis      TEXT NULL,
  recommendation TEXT NULL,
  PRIMARY KEY (user_id, did),
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE,
  FOREIGN KEY (did)     REFERENCES doctors(did)   ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE reviews (
  rid     INT AUTO_INCREMENT PRIMARY KEY,
  did     CHAR(5) NOT NULL,
  hid     INT NOT NULL,
  user_id CHAR(5) NOT NULL,
  rating  TINYINT NOT NULL,
  comment TEXT NULL,
  CHECK (rating BETWEEN 1 AND 5),
  FOREIGN KEY (did)     REFERENCES doctors(did)   ON DELETE CASCADE ON UPDATE CASCADE,
  FOREIGN KEY (hid)     REFERENCES hospitals(hid) ON DELETE CASCADE ON UPDATE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE donates (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    CHAR(5) NOT NULL,             -- donor
  hid        INT NOT NULL,
  origin     VARCHAR(100) NULL,
  blood      ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NOT NULL,
  status     ENUM('Available','Used') NOT NULL DEFAULT 'Available',
  donated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE,
  FOREIGN KEY (hid)     REFERENCES hospitals(hid) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE receives (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  user_id      CHAR(5) NOT NULL,           -- patient who needs it
  hid          INT NOT NULL,
  origin       VARCHAR(100) NULL,
  blood        ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NOT NULL,
  status       ENUM('Waiting','Fulfilled','Cancelled') NOT NULL DEFAULT 'Waiting',
  requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,   -- queue order: first in, first out
  donation_id  INT NULL UNIQUE,            -- the donation that was given
  fulfilled_at DATETIME NULL,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE,
  FOREIGN KEY (hid)     REFERENCES hospitals(hid) ON DELETE CASCADE ON UPDATE CASCADE,
  FOREIGN KEY (donation_id) REFERENCES donates(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE organ_donations (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    CHAR(5) NOT NULL,             -- donor
  hid        INT NOT NULL,
  organ      ENUM('Kidney','Liver','Heart','Lung','Pancreas','Cornea') NOT NULL,
  blood      ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NOT NULL,
  status     ENUM('Pending','Available','Used','Rejected') NOT NULL DEFAULT 'Available',   -- patient pledges start as Pending until a doctor approves
  approved_by CHAR(5) NULL,                -- doctor who approved or rejected a patient pledge
  donated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE,
  FOREIGN KEY (hid)     REFERENCES hospitals(hid) ON DELETE CASCADE ON UPDATE CASCADE,
  FOREIGN KEY (approved_by) REFERENCES doctors(did) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE organ_requests (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  user_id      CHAR(5) NOT NULL,           -- patient who needs it
  hid          INT NOT NULL,
  did          CHAR(5) NULL,             -- requesting doctor
  organ        ENUM('Kidney','Liver','Heart','Lung','Pancreas','Cornea') NOT NULL,
  blood        ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NOT NULL,
  status       ENUM('Waiting','Fulfilled','Cancelled') NOT NULL DEFAULT 'Waiting',
  requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,   -- queue order: first in, first out
  donation_id  INT NULL UNIQUE,            -- the donation that was given
  fulfilled_at DATETIME NULL,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE,
  FOREIGN KEY (hid)     REFERENCES hospitals(hid) ON DELETE CASCADE ON UPDATE CASCADE,
  FOREIGN KEY (did)     REFERENCES doctors(did)   ON DELETE SET NULL ON UPDATE CASCADE,
  FOREIGN KEY (donation_id) REFERENCES organ_donations(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE family_of (
  user1_id CHAR(5) NOT NULL,
  user2_id CHAR(5) NOT NULL,
  PRIMARY KEY (user1_id, user2_id),
  CHECK (user1_id <> user2_id),
  FOREIGN KEY (user1_id) REFERENCES users(user_id) ON DELETE CASCADE,
  FOREIGN KEY (user2_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE family_requests (
  requester_id CHAR(5) NOT NULL,
  target_id    CHAR(5) NOT NULL,
  status       ENUM('pending','accepted','declined') NOT NULL DEFAULT 'pending',
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (requester_id, target_id),
  CHECK (requester_id <> target_id),
  FOREIGN KEY (requester_id) REFERENCES users(user_id) ON DELETE CASCADE,
  FOREIGN KEY (target_id)    REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE allergies (
  user_id CHAR(5) NOT NULL,
  allergy VARCHAR(100) NOT NULL,
  PRIMARY KEY (user_id, allergy),
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE vaccines (
  user_id CHAR(5) NOT NULL,
  vaccine VARCHAR(100) NOT NULL,
  PRIMARY KEY (user_id, vaccine),
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Login accounts: login_id is 'admin', a doctor ID (D1234) or a patient ID (M1234 / F1234)
CREATE TABLE accounts (
  login_id      VARCHAR(10) PRIMARY KEY,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('admin','doctor','patient') NOT NULL,
  must_change   TINYINT(1) NOT NULL DEFAULT 0,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE activity_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  username VARCHAR(30) NOT NULL,
  action VARCHAR(30) NOT NULL,
  table_name VARCHAR(50) NULL,
  details VARCHAR(255) NULL
) ENGINE=InnoDB;
-- The admin account (admin / admin123) and accounts for the sample doctors (password 12345678)
-- are created automatically the first time any page is opened.

-- ---------- Sample data ----------
INSERT INTO users (user_id,name,gender,blood_group,risk_warning,med_history,dob) VALUES
 ('F0001','Aisha Khan','Female','O+','Penicillin allergy','Asthma since childhood','1998-03-14'),
 ('M0001','Omar Farouk','Male','A-','High blood pressure','Hypertension, on medication','1985-11-02'),
 ('F0002','Sara Ali','Female','B+',NULL,'No significant history','2001-07-21'),
 ('M0002','Yusuf Khan','Male','AB+','Diabetic','Type 2 diabetes','1972-01-30');

INSERT INTO doctors (did,name,specialization) VALUES
 ('D0001','Dr. Hassan Malik','Cardiology'),
 ('D0002','Dr. Lina Haddad','Pediatrics'),
 ('D0003','Dr. Imran Shah','General Medicine');

INSERT INTO hospitals (hid,name) VALUES (1,'City General Hospital'),(2,'Green Valley Medical Center');
INSERT INTO pharmacies (pid,online_store,inventory,hid) VALUES (1,1,540,1),(2,0,210,2);
INSERT INTO ambulances (aid,availability,location,emergency_type,user_id) VALUES
 (1,1,'Downtown','Cardiac',NULL),(2,0,'North District','Accident','M0001'),(3,1,'Airport Road','General',NULL);
INSERT INTO equipment (eqid,name,status,hid,lost_service) VALUES
 (1,'MRI Scanner','Working',1,0),(2,'Ventilator','Under maintenance',1,1),(3,'X-Ray Machine','Working',2,0);
INSERT INTO online_consultancy (oid,urgency,issue,availability,user_id,did) VALUES
 (1,'High','Chest pain at night',1,'M0001','D0001'),(2,'Low','Mild fever in child',1,'F0002','D0002');
INSERT INTO employs (hid,did) VALUES (1,'D0001'),(1,'D0003'),(2,'D0002'),(2,'D0003');
INSERT INTO consults (user_id,did,diagnosis,recommendation) VALUES
 ('M0001','D0001','Stage 1 hypertension','Reduce salt, daily walk, follow-up in 4 weeks'),
 ('F0001','D0003','Seasonal asthma flare','Use inhaler as prescribed, avoid dust');
INSERT INTO reviews (did,hid,user_id,rating,comment) VALUES
 ('D0001',1,'M0001',5,'Very thorough and kind.'),('D0003',1,'F0001',4,'Helpful, a bit of a wait.'),('D0002',2,'F0002',5,'Great with kids.');
INSERT INTO donates (user_id,hid,origin,blood) VALUES ('F0001',1,'Voluntary','O+'),('F0002',2,'Voluntary','B+');
INSERT INTO receives (user_id,hid,origin,blood) VALUES ('M0002',1,'Hospital stock','AB+');
INSERT INTO family_of (user1_id,user2_id) VALUES ('F0001','M0002'),('M0001','F0002');
INSERT INTO allergies (user_id,allergy) VALUES ('F0001','Penicillin'),('F0001','Dust'),('F0002','Peanuts');
INSERT INTO vaccines (user_id,vaccine) VALUES ('F0001','COVID-19'),('F0001','Influenza'),('M0001','Hepatitis B'),('F0002','MMR');
