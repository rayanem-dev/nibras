-- 002 : structure de l'école, enseignants, élèves et responsables. Les clés (ecole_id, id) empêchent de relier deux écoles.
CREATE TABLE ms_config (
  k VARCHAR(40) NOT NULL PRIMARY KEY,
  v VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE annees (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  libelle VARCHAR(20) NOT NULL,
  debut DATE NOT NULL,
  fin DATE NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_ref (ecole_id, id),
  UNIQUE KEY uq_libelle (ecole_id, libelle),
  FOREIGN KEY (ecole_id) REFERENCES ecoles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE niveaux (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  cycle ENUM('maternelle','primaire','moyen','secondaire') NOT NULL,
  nom VARCHAR(40) NOT NULL,
  ordre SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_ref (ecole_id, id),
  UNIQUE KEY uq_nom (ecole_id, nom),
  FOREIGN KEY (ecole_id) REFERENCES ecoles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE salles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  nom VARCHAR(40) NOT NULL,
  capacite SMALLINT UNSIGNED NULL,
  UNIQUE KEY uq_ref (ecole_id, id),
  UNIQUE KEY uq_nom (ecole_id, nom),
  FOREIGN KEY (ecole_id) REFERENCES ecoles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE matieres (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  nom VARCHAR(60) NOT NULL,
  nom_ar VARCHAR(60) NULL,
  UNIQUE KEY uq_ref (ecole_id, id),
  UNIQUE KEY uq_nom (ecole_id, nom),
  FOREIGN KEY (ecole_id) REFERENCES ecoles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE enseignants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  nom VARCHAR(120) NOT NULL,
  telephone VARCHAR(30) NULL,
  email VARCHAR(150) NULL,
  heures SMALLINT UNSIGNED NULL,
  utilisateur_id INT UNSIGNED NULL,
  UNIQUE KEY uq_ref (ecole_id, id),
  UNIQUE KEY uq_compte (ecole_id, utilisateur_id),
  FOREIGN KEY (ecole_id) REFERENCES ecoles(id) ON DELETE CASCADE,
  FOREIGN KEY (ecole_id, utilisateur_id) REFERENCES utilisateurs(ecole_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE classes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  annee_id INT UNSIGNED NOT NULL,
  niveau_id INT UNSIGNED NOT NULL,
  nom VARCHAR(40) NOT NULL,
  capacite SMALLINT UNSIGNED NULL,
  salle_id INT UNSIGNED NULL,
  enseignant_id INT UNSIGNED NULL,
  UNIQUE KEY uq_ref (ecole_id, id),
  UNIQUE KEY uq_nom (ecole_id, annee_id, nom),
  FOREIGN KEY (ecole_id, annee_id) REFERENCES annees(ecole_id, id),
  FOREIGN KEY (ecole_id, niveau_id) REFERENCES niveaux(ecole_id, id),
  FOREIGN KEY (ecole_id, salle_id) REFERENCES salles(ecole_id, id),
  FOREIGN KEY (ecole_id, enseignant_id) REFERENCES enseignants(ecole_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE coefficients (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  niveau_id INT UNSIGNED NOT NULL,
  matiere_id INT UNSIGNED NOT NULL,
  coefficient SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  heures SMALLINT UNSIGNED NULL,
  UNIQUE KEY uq_paire (ecole_id, niveau_id, matiere_id),
  FOREIGN KEY (ecole_id, niveau_id) REFERENCES niveaux(ecole_id, id),
  FOREIGN KEY (ecole_id, matiere_id) REFERENCES matieres(ecole_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE affectations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  classe_id INT UNSIGNED NOT NULL,
  matiere_id INT UNSIGNED NOT NULL,
  enseignant_id INT UNSIGNED NOT NULL,
  UNIQUE KEY uq_paire (ecole_id, classe_id, matiere_id),
  FOREIGN KEY (ecole_id, classe_id) REFERENCES classes(ecole_id, id),
  FOREIGN KEY (ecole_id, matiere_id) REFERENCES matieres(ecole_id, id),
  FOREIGN KEY (ecole_id, enseignant_id) REFERENCES enseignants(ecole_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE eleves (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  matricule VARCHAR(20) NOT NULL,
  nom VARCHAR(80) NOT NULL,
  prenom VARCHAR(80) NOT NULL,
  nom_ar VARCHAR(80) NULL,
  prenom_ar VARCHAR(80) NULL,
  sexe ENUM('f','m') NOT NULL,
  naissance DATE NOT NULL,
  regime ENUM('externe','demi_pensionnaire') NOT NULL DEFAULT 'externe',
  entree DATE NULL,
  sortie DATE NULL,
  etat ENUM('preinscrit','inscrit','sorti','archive') NOT NULL DEFAULT 'inscrit',
  consigne VARCHAR(500) NULL,
  UNIQUE KEY uq_ref (ecole_id, id),
  UNIQUE KEY uq_matricule (ecole_id, matricule),
  FOREIGN KEY (ecole_id) REFERENCES ecoles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inscriptions (
  ecole_id INT UNSIGNED NOT NULL,
  eleve_id INT UNSIGNED NOT NULL,
  annee_id INT UNSIGNED NOT NULL,
  classe_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (eleve_id, annee_id),
  FOREIGN KEY (ecole_id, eleve_id) REFERENCES eleves(ecole_id, id) ON DELETE CASCADE,
  FOREIGN KEY (ecole_id, annee_id) REFERENCES annees(ecole_id, id),
  FOREIGN KEY (ecole_id, classe_id) REFERENCES classes(ecole_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE responsables (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT UNSIGNED NOT NULL,
  nom VARCHAR(120) NOT NULL,
  telephone VARCHAR(30) NULL,
  email VARCHAR(150) NULL,
  utilisateur_id INT UNSIGNED NULL,
  UNIQUE KEY uq_ref (ecole_id, id),
  UNIQUE KEY uq_compte (ecole_id, utilisateur_id),
  FOREIGN KEY (ecole_id) REFERENCES ecoles(id) ON DELETE CASCADE,
  FOREIGN KEY (ecole_id, utilisateur_id) REFERENCES utilisateurs(ecole_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE eleve_responsable (
  ecole_id INT UNSIGNED NOT NULL,
  eleve_id INT UNSIGNED NOT NULL,
  responsable_id INT UNSIGNED NOT NULL,
  lien ENUM('mere','pere','tuteur','autre') NOT NULL,
  recuperation TINYINT(1) NOT NULL DEFAULT 1,
  payeur TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (eleve_id, responsable_id),
  FOREIGN KEY (ecole_id, eleve_id) REFERENCES eleves(ecole_id, id) ON DELETE CASCADE,
  FOREIGN KEY (ecole_id, responsable_id) REFERENCES responsables(ecole_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
