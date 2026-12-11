ALTER TABLE players
  ADD COLUMN IF NOT EXISTS reps_jour INT NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS reps_date DATE NULL;

CREATE TABLE IF NOT EXISTS inventory (
  player_id INT NOT NULL, item VARCHAR(32) NOT NULL, qty INT NOT NULL DEFAULT 0,
  PRIMARY KEY (player_id, item));

CREATE TABLE IF NOT EXISTS achats_jour (
  player_id INT NOT NULL, item VARCHAR(32) NOT NULL, jour DATE NOT NULL, qty INT NOT NULL DEFAULT 0,
  PRIMARY KEY (player_id, item, jour));

CREATE TABLE IF NOT EXISTS shadows (
  player_id INT NOT NULL, boss INT NOT NULL,
  PRIMARY KEY (player_id, boss));