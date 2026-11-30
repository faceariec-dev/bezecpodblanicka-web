"""Vytvoří smyšlené pořadí (~3000 běžců) ve dvou listech, pro test hledání."""
import random, sys, openpyxl
random.seed(7)
jm_m = ["Jan","Petr","Pavel","Tomáš","Martin","Jiří","Josef","Lukáš","Ondřej","Václav","Jakub","Michal","David","Karel","Zdeněk"]
jm_z = ["Jana","Petra","Lucie","Eva","Hana","Kateřina","Markéta","Tereza","Lenka","Martina","Veronika","Zuzana","Alena","Ivana"]
pr = ["Novák","Svoboda","Dvořák","Černý","Procházka","Kučera","Veselý","Horák","Němec","Pokorný","Marek","Pospíšil","Hájek","Jelínek","Král","Růžička","Beneš","Fiala","Sedláček","Doležal","Zeman","Kolář","Navrátil","Čermák","Vaněk","Urban","Blažek","Kříž","Kovář","Bartoš"]
kat_m = ["M18","M40","M50","M60","M70"]; kat_z = ["Ž18","Ž35","Ž50","Ž60"]
oddily = ["SK Vlašim","AK Benešov","TJ Sokol Louňovice","Běžci Podblanicka","bez oddílu","Maraton klub Kácov","TJ Neveklov"]
wb = openpyxl.Workbook(); wb.remove(wb.active)
for sheet, jm, kats, n in (("Muži", jm_m, kat_m, 1800), ("Ženy", jm_z, kat_z, 1200)):
    ws = wb.create_sheet(sheet)
    ws.append(["Průběžné pořadí Běžec Podblanicka 2026 – po 21. závodě"]); ws.append([])
    ws.append(["Poř.", "Příjmení a jméno", "Roč.", "Oddíl", "Kat.", "Počet závodů", "Body"])
    rows = []
    for i in range(n):
        p = random.choice(pr)
        if jm is jm_z: p = p[:-1] + "á" if p.endswith(("ý","í")) else (p + "ová")
        rows.append([f"{p} {random.choice(jm)}", random.randint(1950, 2008), random.choice(oddily), random.choice(kats), random.randint(1, 21), random.randint(5, 230)])
    rows.sort(key=lambda r: -r[5])
    for i, r in enumerate(rows, 1): ws.append([i] + r)
wb.save(sys.argv[1])
