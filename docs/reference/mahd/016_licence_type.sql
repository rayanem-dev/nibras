-- Type de licence choisi lors d'une conversion depuis la console JawlaDev (mensuel / annuel) quand aucun paiement n'est enregistré.
ALTER TABLE ms_sites ADD COLUMN licence_type VARCHAR(10) NULL;
