-- 005 : frais de scolarité. Montants en centimes (entiers, jamais de flottants).
CREATE TABLE reglages_frais (
  ecole_id INT UNSIGNED NOT NULL PRIMARY KEY,
  monnaie VARCHAR(8) NOT NULL,
  FOREIGN KEY (ecole_id) REFERENCES ecoles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE frais (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  annee_id INT UNSIGNED NOT NULL,
  libelle VARCHAR(80) NOT NULL,
  categorie ENUM('inscription','scolarite','transport','cantine','autre') NOT NULL,
  montant BIGINT UNSIGNED NOT NULL,
  echeances TINYINT UNSIGNED NOT NULL,
  intervalle TINYINT UNSIGNED NOT NULL,
  UNIQUE KEY uq_ref (ecole_id, id),
  UNIQUE KEY uq_nom (ecole_id, annee_id, libelle),
  FOREIGN KEY (ecole_id, annee_id) REFERENCES annees(ecole_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE echeances (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  eleve_id INT UNSIGNED NOT NULL,
  frais_id INT UNSIGNED NOT NULL,
  libelle VARCHAR(100) NOT NULL,
  date_due DATE NOT NULL,
  montant BIGINT UNSIGNED NOT NULL,
  remise BIGINT UNSIGNED NOT NULL DEFAULT 0,
  motif VARCHAR(200) NULL,
  UNIQUE KEY uq_ref (ecole_id, id),
  KEY idx_eleve (ecole_id, eleve_id),
  FOREIGN KEY (ecole_id, eleve_id) REFERENCES eleves(ecole_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Un règlement = un reçu numéroté. Jamais modifié ni supprimé : il s'annule, le numéro reste.
-- Pas de clé vers l'élève : la pièce comptable survit à la suppression du dossier (nom effacé).
CREATE TABLE reglements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  eleve_id INT UNSIGNED NULL,
  exercice SMALLINT UNSIGNED NOT NULL,
  numero INT UNSIGNED NOT NULL,
  montant BIGINT UNSIGNED NOT NULL,
  mode ENUM('especes','cheque','virement') NOT NULL,
  reference VARCHAR(60) NULL,
  jour_date DATE NOT NULL,
  saisi_par INT UNSIGNED NULL,
  saisi_le DATETIME NOT NULL,
  annule_le DATETIME NULL,
  annule_motif VARCHAR(200) NULL,
  donnees TEXT NOT NULL,
  UNIQUE KEY uq_ref (ecole_id, id),
  UNIQUE KEY uq_numero (ecole_id, exercice, numero),
  KEY idx_eleve (ecole_id, eleve_id),
  FOREIGN KEY (ecole_id) REFERENCES ecoles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE imputations (
  ecole_id INT UNSIGNED NOT NULL,
  reglement_id INT UNSIGNED NOT NULL,
  echeance_id INT UNSIGNED NOT NULL,
  montant BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (reglement_id, echeance_id),
  FOREIGN KEY (ecole_id, reglement_id) REFERENCES reglements(ecole_id, id) ON DELETE CASCADE,
  FOREIGN KEY (ecole_id, echeance_id) REFERENCES echeances(ecole_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Dernier numéro de reçu attribué. Jamais restauré : un numéro remis à une famille n'est pas réutilisé.
CREATE TABLE compteurs (
  ecole_id INT UNSIGNED NOT NULL,
  exercice SMALLINT UNSIGNED NOT NULL,
  dernier INT UNSIGNED NOT NULL,
  PRIMARY KEY (ecole_id, exercice),
  FOREIGN KEY (ecole_id) REFERENCES ecoles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
