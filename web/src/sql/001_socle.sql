-- 001 : socle multisite (écoles, licences, comptes, journal). Une instruction par point-virgule en fin de ligne.
CREATE TABLE ecoles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,
  nom VARCHAR(150) NOT NULL,
  contact_email VARCHAR(150) NULL,
  cree DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ms_sites (
  ecole_id INT UNSIGNED NOT NULL PRIMARY KEY,
  statut ENUM('essai','actif','suspendu') NOT NULL DEFAULT 'essai',
  licence_type VARCHAR(10) NOT NULL DEFAULT 'essai',
  debut DATE NOT NULL,
  essai_fin DATE NULL,
  licence_fin DATE NULL,
  limite_utilisateurs INT UNSIGNED NULL,
  FOREIGN KEY (ecole_id) REFERENCES ecoles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE utilisateurs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NULL,
  identifiant VARCHAR(60) NOT NULL,
  nom VARCHAR(120) NOT NULL,
  email VARCHAR(150) NULL,
  mot_de_passe VARCHAR(255) NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  cree DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  derniere_connexion DATETIME NULL,
  UNIQUE KEY uq_ident (ecole_id, identifiant),
  UNIQUE KEY uq_ecole_id (ecole_id, id),
  FOREIGN KEY (ecole_id) REFERENCES ecoles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE roles_utilisateur (
  ecole_id INT UNSIGNED NOT NULL,
  utilisateur_id INT UNSIGNED NOT NULL,
  role ENUM('direction','secretariat','enseignant','comptable','parent') NOT NULL,
  PRIMARY KEY (utilisateur_id, role),
  FOREIGN KEY (ecole_id, utilisateur_id) REFERENCES utilisateurs(ecole_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE liens (
  jeton CHAR(64) NOT NULL PRIMARY KEY,
  utilisateur_id INT UNSIGNED NOT NULL,
  expire DATETIME NOT NULL,
  FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tentatives (
  cle CHAR(64) NOT NULL,
  le DATETIME NOT NULL,
  KEY idx_tentatives (cle, le)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE journal_acces (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ecole_id INT UNSIGNED NULL,
  utilisateur_id INT UNSIGNED NULL,
  action VARCHAR(40) NOT NULL,
  cible VARCHAR(80) NULL,
  KEY idx_journal (ecole_id, le)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
