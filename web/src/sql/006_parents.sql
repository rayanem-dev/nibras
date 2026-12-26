-- 006 : annonces avec accusé de lecture, justification proposée par le parent.
CREATE TABLE annonces (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  titre VARCHAR(120) NOT NULL,
  texte VARCHAR(2000) NOT NULL,
  cible ENUM('ecole','niveau','classe') NOT NULL,
  cible_id INT UNSIGNED NOT NULL DEFAULT 0,
  auteur_id INT UNSIGNED NULL,
  publie_le DATETIME NOT NULL,
  UNIQUE KEY uq_ref (ecole_id, id),
  FOREIGN KEY (ecole_id) REFERENCES ecoles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE lectures (
  ecole_id INT UNSIGNED NOT NULL,
  annonce_id INT UNSIGNED NOT NULL,
  utilisateur_id INT UNSIGNED NOT NULL,
  lu_le DATETIME NOT NULL,
  PRIMARY KEY (annonce_id, utilisateur_id),
  FOREIGN KEY (ecole_id, annonce_id) REFERENCES annonces(ecole_id, id) ON DELETE CASCADE,
  FOREIGN KEY (ecole_id, utilisateur_id) REFERENCES utilisateurs(ecole_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE presences ADD COLUMN motif_parent VARCHAR(200) NULL;
