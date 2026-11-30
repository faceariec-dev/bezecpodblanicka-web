# Web Běžec Podblanicka (WordPress)

Nový web seriálu podle schváleného náhledu: vlastní téma a jeden vlastní plugin, žádné další pluginy nejsou potřeba.

| Složka | Co to je |
|---|---|
| `plugin/bp-serial` | Plugin „Běžec Podblanicka – seriál“: závody, ročníky, termínovka, fotky a role Fotograf, průběžné pořadí s hledáním, kontaktní formulář, iCal, přesměrování starých adres |
| `theme/bezecpodblanicka` | Téma podle náhledu (písma a obrázky jsou uložené v tématu, nic se nenačítá z Googlu) |
| `dev/` | Ukázková data pro vyzkoušení (na ostrý web nepatří) |
| `bin/build.sh` | Zabalí plugin a téma do ZIPů do `dist/` |

## Instalace na hosting (Wedos, Forpsi, Active24…)

1. Na hostingu založte WordPress jejich instalátorem (PHP 8.1 nebo novější, databáze MySQL/MariaDB).
2. Spusťte `bin/build.sh` (nebo si ZIPy vezměte z projektu), pak v administraci:
   - **Pluginy → Přidat nový → Nahrát plugin** → `bp-serial.zip` → Aktivovat.
   - **Vzhled → Motivy → Přidat nový → Nahrát motiv** → `bezecpodblanicka-tema.zip` → Aktivovat.
3. **Nastavení → Trvalé odkazy** → „Název příspěvku“ → Uložit (jinak nefungují hezké adresy).
4. **Nastavení → Obecné**: časové pásmo **Praha** (podle něj se přepíná příští závod).
5. **Nastavení → Běžec Podblanicka**: kontaktní e-mail (sjednotit info@bezecpodblanicka.cz vs. info@bezec-podblanicka.cz), text „Jak seriál funguje“, Facebook.
6. Doporučené nastavení PHP na hostingu: `upload_max_filesize` a `post_max_size` aspoň 20 MB (kvůli fotkám), rozšíření `zip` (čtení XLSX). Fotky se nahrávají po jedné, takže limit stačí na jednu fotku.
7. Pokud z kontaktního formuláře nechodí e-maily, hosting neumí `mail()`. Pak doinstalujte plugin pro SMTP (např. WP Mail SMTP) a nastavte schránku na doméně.

Stránka **Kontakt** se vytvoří sama při aktivaci pluginu. Menu se vypíše samo (Termínovka, Pořadí, Výsledky a foto, Pravidla, Kontakt); vlastní menu jde nastavit ve **Vzhled → Menu**.

## Adresy webu

| Adresa | Co ukazuje |
|---|---|
| `/` | Příští závod (přepne se sám den po závodě), nadcházející a proběhlé závody sezóny |
| `/zavod/kacovsky-beh-2026/` | Stránka závodu: údaje, výsledky, fotky, odkazy na jiné ročníky |
| `/vysledky/2026/` | Všechny závody ročníku s výsledky a fotkami (archiv) |
| `/poradi/2026/` | Hledání v průběžném pořadí + stažení souboru |
| `/pravidla/2026/` | Pravidla ročníku |
| `/terminovka.ics` | Kalendář závodů do telefonu |
| `/kontakt/` | Kontakt s formulářem |

`/vysledky/`, `/poradi/` a `/pravidla/` bez roku přesměrují na aktuální ročník.

## Jak se web spravuje

**Závod** (menu Závody → Přidat závod): název bez roku (stejný každý rok, podle něj se propojují ročníky), datum, čas, místo, tratě, kdo běží kterou trať, bodovaný ano/ne, propozice (odkaz nebo PDF/DOC), registrace (online / e-mail / telefon / na místě), nepovinně pořadatel, startovné, upozornění („Závod zrušen“) a úvodní fotka. Po závodě se doplní výsledky: odkazy (SportBase, 4timing…) a/nebo soubory PDF/XLS. Druh „Vyhodnocení / jiná akce“ je pro vyhlášení: zobrazí se v termínovce, ale nemá číslo ani výsledky.

- **Zkopírovat z minulého ročníku**: u nového závodu nahoře, nebo v seznamu závodů odkaz „Zkopírovat do nového ročníku“. Vyplní vše kromě data, výsledků a fotek.
- **Termínovka najednou** (Závody → Termínovka najednou): vložíte řádky `6. 3. 2027; Vožický vytrvalostní běh` a web založí všechny závody, údaje převezme z minulého ročníku.

**Ročník** (menu Ročníky): zakládá se sám, když uložíte první závod nového roku. Obsahuje text pravidel (stránka Pravidla), nastavení (počítá se 11 nejlepších, minimum 4 závody, oceňovaná místa, kategorie, body), PDF termínovky a **soubor průběžného pořadí**.

**Průběžné pořadí**: nahrajte XLSX nebo CSV (starý .xls stačí v Excelu uložit jako .xlsx). Web najde řádek se záhlavím (sloupec se jménem/příjmením), načte všechny listy (např. Muži, Ženy) a celé pořadí na webu **nevypisuje**: běžec napíše své jméno a uvidí jen své řádky (diakritika nevadí). Původní soubor si lze stáhnout. Po nahrání nového souboru se pořadí načte znovu automaticky. Do pole „Stav pořadí“ napište např. „po 18. závodě“.

**Fotograf**: Uživatelé → Přidat nového → role **Fotograf**. Po přihlášení vidí jen stránku „Nahrát fotky“: vybere proběhlý závod, přetáhne fotky (desítky najednou), web je zmenší na max. 2000 px a podepíše jménem fotografa. Smazat může jen své fotky. Správce má stejnou stránku pod „Fotky závodů“ a může nahrávat ke kterémukoli závodu.

**Přesměrování starých adres** (Nastavení → Běžec Podblanicka): řádky `/node/219 /zavod/novorocni-konopiste-2016/`, aby fungovaly staré odkazy z Facebooku a Googlu.

## Co zatím chybí

- **Převod archivu 2016–2026** ze současného Drupalu (závody, výsledky, fotky). Potřebuji zálohu databáze a souborů, nebo přístup na hosting; převod udělám skriptem.
- **Automatický výpočet pořadí** z importovaných výsledků (fáze 3 podle auditu). Teď se pořadí nahrává jako hotový XLSX.
- Vektorové logo (SVG) a skutečné fotky z galerie místo ukázkové fotky v hlavičce.
- PDF termínovky se zatím nahrává ručně (pole u ročníku), negeneruje se.

## Vyzkoušení na počítači

S jakýmkoli lokálním WordPressem (LocalWP, wp-env): zkopírujte plugin a téma do `wp-content`, aktivujte a spusťte ukázková data:

```sh
python3 dev/ukazkove-poradi.py /tmp/poradi.xlsx      # smyšlené pořadí, 3000 lidí
wp eval-file dev/ukazkovy-obsah.php /tmp/poradi.xlsx theme/bezecpodblanicka/assets/img/hero.jpg
```

## Testovací web na www.pension48.cz/bp

Workflow `.github/workflows/deploy-test.yml` nahraje WordPress (česky), plugin a téma do podsložky `/bp` na Forpsi, stejně jako Bourák. Pouští se ručně: **Actions → Nasadit testovací web na pension48.cz/bp → Run workflow**.

Jednorázová příprava:
1. **Databáze:** ve Forpsi administraci webhostingu pension48.cz → Databáze → založit novou MySQL databázi (nebo použít volnou). Tabulky mají předponu `bp_`, takže se nic nepotká s jinými weby.
2. **Secrets** v tomto repozitáři (Settings → Secrets and variables → Actions):
   - `SSH_PRIVATE_KEY`, `SSH_KNOWN_HOSTS`, `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `DEPLOY_PATH` – stejné hodnoty jako v repozitáři `pension` (soukromý klíč je soubor `pension48-deploy` z vašeho počítače),
   - `BP_DB_NAME`, `BP_DB_USER`, `BP_DB_PASSWORD`, `BP_DB_HOST` – údaje databáze z kroku 1.
3. Spustit workflow a otevřít **https://www.pension48.cz/bp/** → WordPress se zeptá na název webu a admin účet. Po instalaci se plugin, téma, čeština, časové pásmo a hezké adresy zapnou samy (`deploy/bp-setup.php`). Testovací web je skrytý před vyhledávači.

Další spuštění workflow jen aktualizuje WordPress, téma a plugin; nahrané fotky a nastavení zůstávají.
