-- 004 : périodes, évaluations, notes, appréciations et bulletins figés.
CREATE TABLE reglages_notes (
  ecole_id INT UNSIGNED NOT NULL PRIMARY KEY,
  bareme_maternelle SMALLINT UNSIGNED NOT NULL,
  bareme_primaire SMALLINT UNSIGNED NOT NULL,
  bareme_moyen SMALLINT UNSIGNED NOT NULL,
  bareme_secondaire SMALLINT UNSIGNED NOT NULL,
  non_justifiee ENUM('exclue','zero') NOT NULL,
  rang TINYINT(1) NOT NULL,
  felicitations SMALLINT UNSIGNED NOT NULL,
  tableau SMALLINT UNSIGNED NOT NULL,
  encouragements SMALLINT UNSIGNED NOT NULL,
  FOREIGN KEY (ecole_id) REFERENCES ecoles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE periodes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  annee_id INT UNSIGNED NOT NULL,
  nom VARCHAR(40) NOT NULL,
  ordre SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_ref (ecole_id, id),
  UNIQUE KEY uq_nom (ecole_id, annee_id, nom),
  FOREIGN KEY (ecole_id, annee_id) REFERENCES annees(ecole_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE types_eval (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  nom VARCHAR(40) NOT NULL,
  poids SMALLINT UNSIGNED NOT NULL,
  UNIQUE KEY uq_ref (ecole_id, id),
  UNIQUE KEY uq_nom (ecole_id, nom),
  FOREIGN KEY (ecole_id) REFERENCES ecoles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE evaluations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  classe_id INT UNSIGNED NOT NULL,
  matiere_id INT UNSIGNED NOT NULL,
  periode_id INT UNSIGNED NOT NULL,
  type_id INT UNSIGNED NOT NULL,
  titre VARCHAR(80) NULL,
  jour_date DATE NOT NULL,
  UNIQUE KEY uq_ref (ecole_id, id),
  FOREIGN KEY (ecole_id, classe_id) REFERENCES classes(ecole_id, id),
  FOREIGN KEY (ecole_id, matiere_id) REFERENCES matieres(ecole_id, id),
  FOREIGN KEY (ecole_id, periode_id) REFERENCES periodes(ecole_id, id),
  FOREIGN KEY (ecole_id, type_id) REFERENCES types_eval(ecole_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Note vide et absent « non » : pas encore notée, ce n'est pas un zéro.
CREATE TABLE notes (
  ecole_id INT UNSIGNED NOT NULL,
  evaluation_id INT UNSIGNED NOT NULL,
  eleve_id INT UNSIGNED NOT NULL,
  note DECIMAL(5,2) NULL,
  absent ENUM('non','justifie','non_justifie') NOT NULL DEFAULT 'non',
  PRIMARY KEY (evaluation_id, eleve_id),
  FOREIGN KEY (ecole_id, evaluation_id) REFERENCES evaluations(ecole_id, id) ON DELETE CASCADE,
  FOREIGN KEY (ecole_id, eleve_id) REFERENCES eleves(ecole_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- matiere_id 0 : appréciation générale de la période.
CREATE TABLE appreciations (
  ecole_id INT UNSIGNED NOT NULL,
  eleve_id INT UNSIGNED NOT NULL,
  periode_id INT UNSIGNED NOT NULL,
  matiere_id INT UNSIGNED NOT NULL,
  texte VARCHAR(300) NOT NULL,
  PRIMARY KEY (eleve_id, periode_id, matiere_id),
  FOREIGN KEY (ecole_id, eleve_id) REFERENCES eleves(ecole_id, id) ON DELETE CASCADE,
  FOREIGN KEY (ecole_id, periode_id) REFERENCES periodes(ecole_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE etats_notes (
  ecole_id INT UNSIGNED NOT NULL,
  classe_id INT UNSIGNED NOT NULL,
  periode_id INT UNSIGNED NOT NULL,
  etat ENUM('saisie','valide','publie') NOT NULL,
  publie_le DATETIME NULL,
  PRIMARY KEY (classe_id, periode_id),
  FOREIGN KEY (ecole_id, classe_id) REFERENCES classes(ecole_id, id) ON DELETE CASCADE,
  FOREIGN KEY (ecole_id, periode_id) REFERENCES periodes(ecole_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Copie figée à la publication : ce que les familles ont reçu.
CREATE TABLE bulletins (
  ecole_id INT UNSIGNED NOT NULL,
  classe_id INT UNSIGNED NOT NULL,
  periode_id INT UNSIGNED NOT NULL,
  eleve_id INT UNSIGNED NOT NULL,
  donnees MEDIUMTEXT NOT NULL,
  publie_le DATETIME NOT NULL,
  PRIMARY KEY (eleve_id, periode_id),
  FOREIGN KEY (ecole_id, eleve_id) REFERENCES eleves(ecole_id, id) ON DELETE CASCADE,
  FOREIGN KEY (ecole_id, periode_id) REFERENCES periodes(ecole_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
