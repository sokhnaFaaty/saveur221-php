-- ============================================================
-- Mise a niveau d'une base existante (locale ou en ligne).
-- Ajoute les colonnes que le site utilise si elles manquent.
-- Peut etre relance sans risque : rien n'est efface.
-- ============================================================
BEGIN;

ALTER TABLE categories ADD COLUMN IF NOT EXISTS image VARCHAR(255);

ALTER TABLE notifications ADD COLUMN IF NOT EXISTS client_id INTEGER NULL REFERENCES clients(id);
ALTER TABLE notifications DROP CONSTRAINT IF EXISTS notifications_type_check;
ALTER TABLE notifications ADD CONSTRAINT notifications_type_check
    CHECK (type IN ('NOUVELLE_COMMANDE', 'STOCK_FAIBLE', 'NOUVEL_AVIS', 'COMMANDE_PRETE'));
ALTER TABLE notifications DROP CONSTRAINT IF EXISTS notifications_role_cible_check;
ALTER TABLE notifications ADD CONSTRAINT notifications_role_cible_check
    CHECK (role_cible IN ('GERANT', 'ADMIN', 'CLIENT'));

COMMIT;
