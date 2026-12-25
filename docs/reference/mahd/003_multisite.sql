-- 003 : multisite (statuts essai / actif / suspendu, licences, paiements du forfait, demandes d'évaluation, journal d'accès support)
CREATE TABLE ms_config (
  k VARCHAR(40) NOT NULL PRIMARY KEY,
  v TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ms_sites (
  creche_id INT UNSIGNED NOT NULL PRIMARY KEY,
  statut ENUM('essai','actif','suspendu') NOT NULL DEFAULT 'actif',
  essai_fin DATE NULL,
  licence_fin DATE NULL,
  prix INT UNSIGNED NULL,
  note VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ms_payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  creche_name VARCHAR(150) NOT NULL,
  amount INT UNSIGNED NOT NULL,
  months TINYINT UNSIGNED NOT NULL DEFAULT 1,
  paid_at DATE NOT NULL,
  method ENUM('cash','transfer','cheque') NOT NULL DEFAULT 'cash',
  doc_kind ENUM('recu','facture') NOT NULL DEFAULT 'recu',
  doc_no INT UNSIGNED NOT NULL,
  period_from DATE NOT NULL,
  period_to DATE NOT NULL,
  note VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_ms_doc (doc_kind, doc_no),
  KEY idx_ms_pay_creche (creche_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ms_prospects (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  creche_name VARCHAR(150) NOT NULL,
  contact_name VARCHAR(120) NOT NULL,
  email VARCHAR(150) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  city VARCHAR(80) NULL,
  message VARCHAR(500) NULL,
  statut ENUM('nouveau','converti','refuse') NOT NULL DEFAULT 'nouveau',
  creche_id INT UNSIGNED NULL,
  ip_hash CHAR(64) NULL,
  note VARCHAR(255) NULL,
  KEY idx_ms_prospect_ip (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ms_audit (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  real_user_id INT UNSIGNED NULL,
  target_user_id INT UNSIGNED NULL,
  creche_id INT UNSIGNED NULL,
  event VARCHAR(30) NOT NULL,
  detail VARCHAR(255) NULL,
  KEY idx_ms_audit_creche (creche_id, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO ms_sites (creche_id, statut) SELECT id, 'actif' FROM creches
