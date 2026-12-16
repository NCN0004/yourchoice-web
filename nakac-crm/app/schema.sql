-- CRM NAKAC – databáza (MySQL / MariaDB, utf8mb4)
SET NAMES utf8mb4;

CREATE TABLE pouzivatel (
  id INT AUTO_INCREMENT PRIMARY KEY,
  meno VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  heslo_hash VARCHAR(255) NOT NULL,
  rola ENUM('admin','obchod','prehliadanie') NOT NULL DEFAULT 'prehliadanie',
  aktivny TINYINT(1) NOT NULL DEFAULT 1,
  zle_pokusy INT NOT NULL DEFAULT 0,
  zamknute_do DATETIME NULL,
  vytvorene DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

CREATE TABLE prihlasenie_zariadenie (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pouzivatel_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  overene DATETIME NULL,
  posledne DATETIME NULL,
  FOREIGN KEY (pouzivatel_id) REFERENCES pouzivatel(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

CREATE TABLE projekt (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nazov VARCHAR(120) NOT NULL,
  skratka VARCHAR(10) NOT NULL UNIQUE,
  farba CHAR(7) NOT NULL DEFAULT '#174FBF',
  aktivny TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

CREATE TABLE kraj (
  id TINYINT PRIMARY KEY,
  nazov VARCHAR(60) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

CREATE TABLE organizacia (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nazov VARCHAR(255) NOT NULL,
  typ ENUM('vysoka_skola','fakulta','firma','stredna_skola','institucia','ina') NOT NULL,
  nadradena_id INT NULL,
  ico VARCHAR(20) NULL, dic VARCHAR(20) NULL, ic_dph VARCHAR(20) NULL,
  ulica VARCHAR(190) NULL, psc VARCHAR(10) NULL, mesto VARCHAR(120) NULL, stat CHAR(2) NOT NULL DEFAULT 'SK',
  kraj_id TINYINT NULL,
  web VARCHAR(255) NULL,
  pocet_vystavovatelov INT NOT NULL DEFAULT 1,
  poznamka TEXT NULL,
  vytvorene DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (typ), INDEX (ico), INDEX (mesto), INDEX (kraj_id),
  FOREIGN KEY (nadradena_id) REFERENCES organizacia(id) ON DELETE SET NULL,
  FOREIGN KEY (kraj_id) REFERENCES kraj(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

CREATE TABLE kontakt (
  id INT AUTO_INCREMENT PRIMARY KEY,
  organizacia_id INT NOT NULL,
  meno VARCHAR(190) NOT NULL,
  funkcia VARCHAR(190) NULL,
  suhlas_novinky TINYINT(1) NOT NULL DEFAULT 0,
  suhlas_datum DATE NULL,
  poznamka TEXT NULL,
  FOREIGN KEY (organizacia_id) REFERENCES organizacia(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

-- viac e-mailov a telefónov na kontakt aj na školu
CREATE TABLE kontakt_udaj (
  id INT AUTO_INCREMENT PRIMARY KEY,
  organizacia_id INT NOT NULL,
  kontakt_id INT NULL,
  druh ENUM('email','telefon') NOT NULL,
  hodnota VARCHAR(190) NOT NULL,
  INDEX (hodnota),
  FOREIGN KEY (organizacia_id) REFERENCES organizacia(id) ON DELETE CASCADE,
  FOREIGN KEY (kontakt_id) REFERENCES kontakt(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

CREATE TABLE podujatie (
  id INT AUTO_INCREMENT PRIMARY KEY,
  projekt_id INT NOT NULL,
  rocnik VARCHAR(9) NOT NULL,            -- napr. 2026/27
  nazov VARCHAR(190) NOT NULL,           -- KNV Bratislava 2027 / Kam po strednej 1/2027
  druh ENUM('podujatie','cislo_casopisu') NOT NULL DEFAULT 'podujatie',
  mesto VARCHAR(120) NULL, kraj_id TINYINT NULL,
  datum DATE NULL, miesto VARCHAR(190) NULL,
  kapacita INT NULL,                     -- stánky alebo inzertné plochy
  uzavierka DATE NULL,
  FOREIGN KEY (projekt_id) REFERENCES projekt(id),
  FOREIGN KEY (kraj_id) REFERENCES kraj(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

CREATE TABLE cennik_polozka (
  id INT AUTO_INCREMENT PRIMARY KEY,
  projekt_id INT NOT NULL,
  rocnik VARCHAR(9) NOT NULL,
  nazov VARCHAR(190) NOT NULL,
  jednotka VARCHAR(40) NOT NULL DEFAULT 'ks',
  velkost_m2 DECIMAL(6,2) NULL,          -- veľkosť stánku (4, 8, 12 m²…)
  cena_bez_dph DECIMAL(10,2) NOT NULL,
  sadzba_dph DECIMAL(4,2) NOT NULL DEFAULT 23.00,
  platne_od DATE NOT NULL, platne_do DATE NULL,
  aktivna TINYINT(1) NOT NULL DEFAULT 1,
  povinna TINYINT(1) NOT NULL DEFAULT 0,  -- pridá sa ku každej objednávke (registračný poplatok)
  FOREIGN KEY (projekt_id) REFERENCES projekt(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

CREATE TABLE objednavka (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cislo VARCHAR(20) NOT NULL UNIQUE,
  organizacia_id INT NOT NULL,
  kontakt_id INT NULL,
  podujatie_id INT NOT NULL,
  stav ENUM('nova','potvrdena','fakturovana','zaplatena','zrusena','stornovana','nefakturovat','zaujem') NOT NULL DEFAULT 'nova',
  zdroj ENUM('nakac','rucne','import') NOT NULL DEFAULT 'rucne',
  stanok VARCHAR(40) NULL,
  poznamka TEXT NULL,
  vytvorene DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  vytvoril_id INT NULL,
  INDEX (stav), INDEX (podujatie_id),
  FOREIGN KEY (organizacia_id) REFERENCES organizacia(id),
  FOREIGN KEY (kontakt_id) REFERENCES kontakt(id) ON DELETE SET NULL,
  FOREIGN KEY (podujatie_id) REFERENCES podujatie(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

-- cena sa kopíruje z cenníka => nový cenník nezmení staré objednávky
CREATE TABLE objednavka_polozka (
  id INT AUTO_INCREMENT PRIMARY KEY,
  objednavka_id INT NOT NULL,
  cennik_polozka_id INT NULL,
  nazov VARCHAR(190) NOT NULL,
  mnozstvo DECIMAL(10,2) NOT NULL DEFAULT 1,
  velkost_m2 DECIMAL(6,2) NULL,
  cena_bez_dph DECIMAL(10,2) NOT NULL,
  sadzba_dph DECIMAL(4,2) NOT NULL,
  zlava_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
  pocet_vystavovatelov INT NULL,
  FOREIGN KEY (objednavka_id) REFERENCES objednavka(id) ON DELETE CASCADE,
  FOREIGN KEY (cennik_polozka_id) REFERENCES cennik_polozka(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

CREATE TABLE faktura (
  id INT AUTO_INCREMENT PRIMARY KEY,
  objednavka_id INT NOT NULL,
  superfaktura_id VARCHAR(40) NULL,
  cislo VARCHAR(40) NULL,
  suma_bez_dph DECIMAL(10,2) NOT NULL,
  suma_s_dph DECIMAL(10,2) NOT NULL,
  vystavena DATE NULL, splatnost DATE NULL,
  zaplatena DATE NULL,
  pdf_url VARCHAR(255) NULL,
  zostava DECIMAL(10,2) NULL, sf_suma DECIMAL(10,2) NULL,
  FOREIGN KEY (objednavka_id) REFERENCES objednavka(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

CREATE TABLE naklad (
  id INT AUTO_INCREMENT PRIMARY KEY,
  podujatie_id INT NOT NULL,
  polozka VARCHAR(190) NOT NULL,
  kategoria ENUM('priestor','technika','tlac','distribucia','reklama','ludia','catering','cestovne','ine') NOT NULL,
  cena_bez_dph DECIMAL(10,2) NOT NULL,
  sadzba_dph DECIMAL(4,2) NOT NULL DEFAULT 23.00,
  dph DECIMAL(10,2) AS (ROUND(cena_bez_dph * sadzba_dph / 100, 2)) STORED,
  cena_s_dph DECIMAL(10,2) AS (cena_bez_dph + ROUND(cena_bez_dph * sadzba_dph / 100, 2)) STORED,
  dodavatel VARCHAR(190) NULL, doklad VARCHAR(60) NULL,
  zaplatene TINYINT(1) NOT NULL DEFAULT 0,
  plan TINYINT(1) NOT NULL DEFAULT 0,      -- plánovaný vs skutočný náklad
  FOREIGN KEY (podujatie_id) REFERENCES podujatie(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

CREATE TABLE ucast_skoly (
  id INT AUTO_INCREMENT PRIMARY KEY,
  organizacia_id INT NOT NULL,           -- stredná škola
  podujatie_id INT NOT NULL,             -- zastávka KNV
  typ ENUM('organizovane','iba_studenti') NOT NULL,  -- "neboli" = bez záznamu
  pocet INT NULL, poznamka VARCHAR(255) NULL,
  UNIQUE KEY (organizacia_id, podujatie_id),
  FOREIGN KEY (organizacia_id) REFERENCES organizacia(id) ON DELETE CASCADE,
  FOREIGN KEY (podujatie_id) REFERENCES podujatie(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

CREATE TABLE uloha (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nazov VARCHAR(255) NOT NULL,
  pouzivatel_id INT NULL, organizacia_id INT NULL, objednavka_id INT NULL, podujatie_id INT NULL,
  termin DATE NULL, hotovo DATETIME NULL,
  stav VARCHAR(20) NOT NULL DEFAULT 'nova', pripomenut DATETIME NULL,
  automaticka TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (pouzivatel_id) REFERENCES pouzivatel(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

-- história: kto čo urobil
CREATE TABLE aktivita (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  pouzivatel_id INT NULL,
  objekt VARCHAR(30) NOT NULL, objekt_id INT NOT NULL,
  akcia VARCHAR(60) NOT NULL, detail TEXT NULL,
  cas DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (objekt, objekt_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

CREATE TABLE nastavenie (
  kluc VARCHAR(60) PRIMARY KEY,
  hodnota TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci;

-- výsledok podujatia (zisk zo súm bez DPH – NAKAC je platiteľ DPH)
CREATE VIEW vysledok_podujatia AS
SELECT p.id, p.nazov, p.rocnik, p.projekt_id, p.kapacita,
  COALESCE(pr.prijmy,0) AS prijmy, COALESCE(n.naklady,0) AS naklady,
  COALESCE(pr.prijmy,0) - COALESCE(n.naklady,0) AS zisk,
  COALESCE(pr.predane,0) AS predane
FROM podujatie p
LEFT JOIN (SELECT o.podujatie_id, COUNT(DISTINCT o.id) predane,
   SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)) prijmy
   FROM objednavka o JOIN objednavka_polozka op ON op.objednavka_id=o.id
   WHERE o.stav<>'zrusena' GROUP BY o.podujatie_id) pr ON pr.podujatie_id=p.id
LEFT JOIN (SELECT podujatie_id, SUM(cena_bez_dph) naklady FROM naklad WHERE plan=0 GROUP BY podujatie_id) n ON n.podujatie_id=p.id;

-- základné údaje
INSERT INTO kraj VALUES (1,'Bratislavský'),(2,'Trnavský'),(3,'Trenčiansky'),(4,'Nitriansky'),(5,'Žilinský'),(6,'Banskobystrický'),(7,'Prešovský'),(8,'Košický');
INSERT INTO projekt (nazov,skratka,farba) VALUES ('Kam na vysokú','KNV','#2E7D4F'),('JobSpoT','JS','#C26A12'),('Kam po strednej','KPS','#2F6FB0'),('Interview Day','ID','#7A55B0'),('Kam na strednú','KNS','#56636B');
INSERT INTO nastavenie VALUES ('notif_od','crm@nakac.sk'),('notif_komu','info@nakac.sk'),('report_cas','08:00');
