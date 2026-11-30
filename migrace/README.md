# Převod archivu ze starého webu

1. Workflow `.github/workflows/stary-web.yml` (běží na GitHubu při změně v `migrace/`) projde starý web bezecpodblanicka.cz (jen HTML stránky), vytvoří `import.json` a zkušebně ho naimportuje do čistého WordPressu (výsledek v `migrace/vystup/test-importu.md`).
2. `migrace/zpracovat.py` z nich vytvoří `migrace/vystup/import.json`: závody, odkazy a soubory výsledků, fotky a staré adresy. Soubory a fotky jsou v něm jako odkazy na starý web.
3. Na novém webu: **Závody → Import ze starého webu** → nahrát `import.json` → Spustit. Fotky a soubory si web stáhne sám ze starého webu (nebo `wp bp import import.json`).
