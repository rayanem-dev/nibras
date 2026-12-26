-- 003 : emploi du temps, présences et cartes d'appel. Heures en minutes depuis minuit, jour 0 = dimanche.
CREATE TABLE reglages (
  ecole_id INT UNSIGNED NOT NULL PRIMARY KEY,
  jours VARCHAR(13) NOT NULL,
  appel_maternelle ENUM('demi','seance') NOT NULL,
  appel_primaire ENUM('demi','seance') NOT NULL,
  appel_moyen ENUM('demi','seance') NOT NULL,
  appel_secondaire ENUM('demi','seance') NOT NULL,
  FOREIGN KEY (ecole_id) REFERENCES ecoles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE disponibilites (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  enseignant_id INT UNSIGNED NOT NULL,
  jour TINYINT UNSIGNED NOT NULL,
  debut SMALLINT UNSIGNED NOT NULL,
  fin SMALLINT UNSIGNED NOT NULL,
  FOREIGN KEY (ecole_id, enseignant_id) REFERENCES enseignants(ecole_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE creneaux (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  classe_id INT UNSIGNED NOT NULL,
  matiere_id INT UNSIGNED NOT NULL,
  enseignant_id INT UNSIGNED NOT NULL,
  salle_id INT UNSIGNED NULL,
  jour TINYINT UNSIGNED NOT NULL,
  debut SMALLINT UNSIGNED NOT NULL,
  fin SMALLINT UNSIGNED NOT NULL,
  KEY idx_jour (ecole_id, jour),
  FOREIGN KEY (ecole_id, classe_id) REFERENCES classes(ecole_id, id),
  FOREIGN KEY (ecole_id, matiere_id) REFERENCES matieres(ecole_id, id),
  FOREIGN KEY (ecole_id, enseignant_id) REFERENCES enseignants(ecole_id, id),
  FOREIGN KEY (ecole_id, salle_id) REFERENCES salles(ecole_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Une séance = un appel fait. « cle » : c<créneau>, am ou pm. Le libellé et l'heure sont figés : l'historique survit à l'emploi du temps.
CREATE TABLE seances (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  classe_id INT UNSIGNED NOT NULL,
  jour_date DATE NOT NULL,
  cle VARCHAR(12) NOT NULL,
  libelle VARCHAR(60) NULL,
  debut SMALLINT UNSIGNED NULL,
  saisi_par INT UNSIGNED NULL,
  saisi_le DATETIME NOT NULL,
  UNIQUE KEY uq_ref (ecole_id, id),
  UNIQUE KEY uq_appel (ecole_id, classe_id, jour_date, cle),
  FOREIGN KEY (ecole_id, classe_id) REFERENCES classes(ecole_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE presences (
  ecole_id INT UNSIGNED NOT NULL,
  seance_id INT UNSIGNED NOT NULL,
  eleve_id INT UNSIGNED NOT NULL,
  etat ENUM('present','absent','retard','sorti') NOT NULL,
  minutes SMALLINT UNSIGNED NULL,
  motif VARCHAR(200) NULL,
  justifie_le DATETIME NULL,
  PRIMARY KEY (seance_id, eleve_id),
  KEY idx_eleve (ecole_id, eleve_id),
  FOREIGN KEY (ecole_id, seance_id) REFERENCES seances(ecole_id, id) ON DELETE CASCADE,
  FOREIGN KEY (ecole_id, eleve_id) REFERENCES eleves(ecole_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Carte d'appel : un identifiant aléatoire révocable, rien d'autre.
CREATE TABLE cartes (
  ecole_id INT UNSIGNED NOT NULL,
  eleve_id INT UNSIGNED NOT NULL PRIMARY KEY,
  jeton CHAR(24) NOT NULL,
  UNIQUE KEY uq_jeton (jeton),
  FOREIGN KEY (ecole_id, eleve_id) REFERENCES eleves(ecole_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
