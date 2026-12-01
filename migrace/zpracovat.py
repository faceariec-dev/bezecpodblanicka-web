#!/usr/bin/env python3
"""Ze staženého starého webu (Drupal) vytvoří import.json pro nový web.

Použití: python3 zpracovat.py <složka www.bezecpodblanicka.cz> <výstup import.json>

Zdroj dat:
  /vysledky-zavodu/<rok>   tabulka závodů: název, datum, PDF/XLS, odkaz na výsledky, odkaz na fotky
                           + nahoře soubory konečného pořadí ročníku
  /fotogalerie/<rok>       seznam galerií ročníku (název, datum, odkaz)
  galerie (node)           fotky v plné velikosti (odkazy colorbox)
  /<zavod>-<rok>           stránka závodu aktuální termínovky (termín, místo, tratě, propozice)
Soubory a fotky zůstávají v import.json jako odkazy na starý web; nový web si je stáhne sám.
"""
import json
import os
import re
import sys
import unicodedata
from datetime import date
from difflib import SequenceMatcher

from bs4 import BeautifulSoup

BASE = 'https://www.bezecpodblanicka.cz'
ROKY = range(2016, date.today().year + 2)


def soup(path):
    with open(path, encoding='utf-8', errors='replace') as f:
        return BeautifulSoup(f, 'lxml')


def norm(s):
    s = unicodedata.normalize('NFKD', s or '').encode('ascii', 'ignore').decode().lower()
    return re.sub(r'[^a-z0-9]+', ' ', s).strip()


def abs_url(href):
    if not href:
        return ''
    href = href.strip()
    if href.startswith('//'):
        return 'https:' + href
    if href.startswith('/'):
        return BASE + href
    return href


def rel(href):
    """Cesta na starém webu z absolutní nebo relativní adresy."""
    m = re.match(r'^(?:https?://(?:www\.)?bezecpodblanicka\.cz)?(/[^?#]*)', href or '')
    return m.group(1).rstrip('/') if m else ''


def dmy(s):
    m = re.search(r'(\d{2})/(\d{2})/(\d{4})', s or '')
    return f'{m.group(3)}-{m.group(2)}-{m.group(1)}' if m else ''


def page_ids(s):
    short = s.select_one('link[rel=shortlink]')
    canon = s.select_one('link[rel=canonical]')
    return (rel(short['href']) if short else ''), (rel(canon['href']) if canon else '')


# Stejný závod pod jiným názvem na starém webu → jednotný název (doplňte podle potřeby).
ALIASY = {
    'beh na kamenny stul rataje n s': 'Běh na Kamenný stůl',
    'beh na rozhlednu vesely vrch': 'Běh na Veselý vrch',
    'vesely vrch': 'Běh na Veselý vrch',
    'podzimni beh lyzaru senohraby': 'Podzimní běh lyžařů',
    'mlada vozice': 'Vožický vytrvalostní běh',
    'od nevidim do nevidim stribrna skalice': 'Běh od nevidím do nevidím',
    'beh od nevidim do nevidim': 'Běh od nevidím do nevidím',
    'sedlec javorova skala': 'Běh na Javorovou skálu',
    'vlasim petka': 'Vlašimská pětka',
    'vlasimska petka na draze': 'Vlašimská pětka',
}


def sloucit(a, b):
    """Doplní závod a údaji ze stejného závodu b (stejný název a datum)."""
    for k in ('vysledky_odkazy', 'vysledky_soubory', 'fotky', 'stare_adresy'):
        for x in b.get(k, []):
            if x not in a.setdefault(k, []):
                a[k].append(x)
    for k, v in b.items():
        if k not in a or not a[k]:
            a[k] = v
    a['stare_adresy'].append(b.get('klic', ''))


def sjednotit_nazvy(zavody):
    """Název závodu má být každý rok stejný (podle něj se propojují ročníky).

    Odstraní rok a poznámku v závorce, překlepy a varianty (Podzimni/Podzimní, fašizmu/fašismu)
    sjednotí na nejčastější zápis.
    """
    for z in zavody:
        n = z['nazev']
        if z.get('typ') == 'vyhodnoceni':
            continue
        n = ALIASY.get(norm(n), n)
        if re.search(r'nebodovan', n, re.I):
            z['bodovany'] = False
        n = re.sub(r'\s*\((?:[^)]*nebodovan[^)]*)\)', '', n, flags=re.I)
        n = re.sub(r'\s+(19|20)\d{2}\b', '', n).strip(' -')
        z['nazev'] = n
    skupiny = []
    for z in zavody:
        if z.get('typ') == 'vyhodnoceni':
            continue
        for sk in skupiny:
            if SequenceMatcher(None, norm(sk[0]['nazev']), norm(z['nazev'])).ratio() >= 0.85:
                sk.append(z)
                break
        else:
            skupiny.append([z])
    for sk in skupiny:
        pocty = {}
        for z in sk:
            n = z['nazev']
            n = n[0].upper() + n[1:]
            pocty[n] = pocty.get(n, 0) + 1
        nej = max(pocty.items(), key=lambda kv: (kv[1], kv[0] != kv[0].lower()))[0]
        for z in sk:
            z['nazev'] = nej


def main(root, out):
    # --- Galerie: všechny stažené stránky typu fotogalerie, podle /node/N i hezké adresy.
    galerie = {}
    for dirpath, _, files in os.walk(root):
        for fn in files:
            p = os.path.join(dirpath, fn)
            try:
                s = soup(p)
            except Exception:
                continue
            body = s.body.get('class', []) if s.body else []
            if 'node-type-fotogalerie' not in body:
                continue
            node, canon = page_ids(s)
            if node in galerie:
                continue
            title = s.select_one('#block-system-main [property="dc:title"]')
            fotky = []
            for a in s.select('#block-system-main a.colorbox, #block-system-main .field-name-field-fotografie a'):
                u = abs_url(a.get('href'))
                if re.search(r'\.(jpe?g|png|gif|webp)(\?|$)', u, re.I) and u not in fotky:
                    fotky.append(u)
            text = s.select_one('#block-system-main .field-name-body')
            autor = ''
            if text:
                m = re.search(r'(?:foto|fotil[a]?|autor)\s*[:\-]\s*([^\n,.;]{3,60})', text.get_text('\n'), re.I)
                autor = m.group(1).strip() if m else ''
            g = {'node': node, 'cesta': canon, 'nazev': title['content'] if title else (s.title.get_text().split('|')[0].strip() if s.title else ''),
                 'fotky': fotky, 'fotograf': autor, 'datum': ''}
            for k in (node, canon):
                if k:
                    galerie[k] = g

    # Datum galerie ze seznamu /fotogalerie/<rok>.
    fg_dir = os.path.join(root, 'fotogalerie')
    if os.path.isdir(fg_dir):
        for fn in sorted(os.listdir(fg_dir)):
            if not re.match(r'^\d{4}(\?page=\d+)?$', fn):
                continue
            s = soup(os.path.join(fg_dir, fn))
            for a in s.select('.view-fotogalerie a[href]'):
                g = galerie.get(rel(a['href']))
                el = a
                while g and el is not None and not el.select_one('.date-display-single'):
                    el = el.parent
                if g and el is not None and not g['datum']:
                    g['datum'] = dmy(el.select_one('.date-display-single').get_text())

    # --- Stránky závodů aktuální termínovky (/<nazev>-<rok>).
    stranky = {}
    for fn in os.listdir(root):
        m = re.match(r'^(.+)-(\d{4})$', fn)
        p = os.path.join(root, fn)
        if not m or not os.path.isfile(p):
            continue
        s = soup(p)
        if 'node-type-page' in (s.body.get('class', []) if s.body else []) or not s.select_one('.field-name-body'):
            pass
        body = s.select_one('#block-system-main .field-name-body')
        title = s.select_one('#block-system-main [property="dc:title"]')
        if not body or not title:
            continue
        node, canon = page_ids(s)
        for br in body.find_all('br'):
            br.replace_with('\n')
        for el in body.find_all(['p', 'div', 'li', 'h2', 'h3', 'h4', 'strong', 'b']):
            el.append('\n')
        lines = [re.sub(r'\s+', ' ', l).strip() for l in body.get_text('').split('\n')]
        lines = [l for l in lines if l]
        info = {'stara_adresa': '/' + fn, 'node': node, 'text': '\n'.join(lines)}

        def after(label):
            for i, l in enumerate(lines):
                mm = re.match(r'^' + label + r'[^:]*:\s*(.*)$', l, re.I)
                if mm:
                    rest = mm.group(1).strip()
                    return rest if len(rest) > 2 else (lines[i + 1] if i + 1 < len(lines) else '')
            return ''
        info['misto'] = after('místo')
        info['trate'] = after('délka')
        mt = re.search(r'(?:v|od)\s+(\d{1,2})[:.](\d{2})', after('termín'))
        info['cas'] = f'{int(mt.group(1))}:{mt.group(2)}' if mt else ''
        for a in body.find_all('a', href=True):
            u = abs_url(a['href'])
            t = (a.get_text() + ' ' + u).lower()
            if 'propozic' in t and not info.get('propozice_url') and not info.get('propozice_soubor'):
                # Soubor na starém webu se zkopíruje (starý web jednou zmizí), cizí odkaz zůstane odkazem.
                if 'bezecpodblanicka.cz' in u and re.search(r'\.(pdf|docx?|xlsx?)$', u, re.I):
                    info['propozice_soubor'] = {'url': u, 'popis': 'Propozice ' + title['content']}
                else:
                    info['propozice_url'] = u
            elif re.search(r'registr|prihlas|přihlá', t) and not info.get('reg_online'):
                info['reg_online'] = u
        # Datum z textu „Termín: sobota 11. dubna 2026“ (rok v adrese stránky bývá starý).
        mesice = ['ledna', 'unora', 'brezna', 'dubna', 'kvetna', 'cervna', 'cervence', 'srpna', 'zari', 'rijna', 'listopadu', 'prosince']
        md = re.search(r'(\d{1,2})\.\s*([a-z]+)\s+(\d{4})', norm(after('termín')).replace(' ', ' ') and unicodedata.normalize('NFKD', after('termín')).encode('ascii', 'ignore').decode().lower())
        if md and md.group(2) in mesice:
            info['datum'] = f'{md.group(3)}-{mesice.index(md.group(2)) + 1:02d}-{int(md.group(1)):02d}'
        if info.get('datum'):
            stranky[('@', info['datum'])] = info  # stránka popisuje závod tohoto data
        else:
            stranky[(norm(title['content']), int(m.group(2)))] = info

    # --- Výsledky po ročnících.
    zavody, rocniky, pouzite = [], [], set()
    for rok in ROKY:
        p = os.path.join(root, 'vysledky-zavodu', str(rok))
        if not os.path.isfile(p):
            continue
        s = soup(p)
        tabs = s.select_one('.tabs .active')
        if tabs and str(rok) not in tabs.get_text():
            continue  # starý web místo neexistujícího roku ukazuje jiný ročník
        r = {'rok': rok, 'stare_adresy': [f'/vysledky-zavodu/{rok}', f'/fotogalerie/{rok}']}
        for tr in s.select('.view-prubezny-stav tr'):
            nazev = tr.select_one('.views-field-title')
            nazev = nazev.get_text(' ', strip=True) if nazev else ''
            xls = tr.select_one('.views-field-field-soubor-xls a')
            pdf = tr.select_one('.views-field-field-soubor-pdf-stav a')
            if dmy(tr.get_text())[:4] != str(rok):
                continue
            if 'vyhlášení' in nazev.lower():
                f = xls or pdf
                if f:
                    r['vyhlaseni_soubor'] = {'url': abs_url(f['href']), 'popis': nazev}
            elif 'poradi_soubor' not in r and (xls or pdf):
                if xls:
                    r['poradi_soubor'] = {'url': abs_url(xls['href']), 'popis': nazev}
                if pdf and 'vyhlaseni_soubor' not in r:
                    r['vyhlaseni_soubor'] = {'url': abs_url(pdf['href']), 'popis': nazev + ' (PDF)'}
                r['poradi_stav'] = 'konečné' if 'konečn' in nazev.lower() else nazev
        rocniky.append(r)

        for tr in s.select('.view-vysledky-zavodu tr'):
            t = tr.select_one('.views-field-title')
            d = dmy(tr.select_one('.views-field-field-datum-vysledky').get_text() if tr.select_one('.views-field-field-datum-vysledky') else '')
            if not t or not d:
                continue
            nazev = t.get_text(' ', strip=True)
            z = {'nazev': nazev, 'datum': d, 'vysledky_odkazy': [], 'vysledky_soubory': [], 'fotky': [], 'stare_adresy': []}
            for a in tr.select('.views-field-field-soubor-pdf a'):
                z['vysledky_soubory'].append({'url': abs_url(a['href']), 'popis': f'Výsledky {nazev} {d[:4]}'})
            for a in tr.select('.views-field-field-odkaz a'):
                u = abs_url(a['href'])
                if rel(u) and 'bezecpodblanicka.cz' in u and re.search(r'\.(pdf|xlsx?|docx?)$', u, re.I):
                    z['vysledky_soubory'].append({'url': u, 'popis': f'Výsledky {nazev} {d[:4]}'})
                else:
                    # Irontime přesunul výsledky: vysledky.irontime.cz/result211/ → irontime.cz/vysledky211/
                    u = re.sub(r'^https?://vysledky\.irontime\.cz/(?:results?|vysledky)(\d+)/?', r'https://irontime.cz/vysledky\1/', u)
                    z['vysledky_odkazy'].append({'url': u, 'popis': ''})
            for a in tr.select('.views-field-field-odkaz-na-fotky a'):
                u = abs_url(a['href'])
                g = galerie.get(rel(u)) if 'bezecpodblanicka.cz' in u or u.startswith(BASE) else None
                if g:
                    z['fotky'] = [{'url': f, 'fotograf': g['fotograf']} for f in g['fotky']]
                    z['stare_adresy'] += [x for x in (g['node'], g['cesta']) if x]
                    pouzite.add(id(g))
                else:
                    z['foto_odkaz'] = u
            info = stranky.get(('@', d)) or stranky.get((norm(nazev), int(d[:4])))
            if info:
                z['klic'] = info['stara_adresa']
                z['stare_adresy'] += [x for x in (info['node'],) if x]
                for k in ('misto', 'trate', 'cas', 'propozice_url', 'propozice_soubor', 'reg_online'):
                    if info.get(k):
                        z[k] = info[k]
            else:
                z['klic'] = f'/vysledky-zavodu/{d[:4]}#{norm(nazev).replace(" ", "-")}-{d}'
            zavody.append(z)

    # --- Galerie bez řádku ve výsledcích: přiřadit podle názvu a data, jinak jako „jiná akce“.
    for g in {id(g): g for g in galerie.values()}.values():
        if id(g) in pouzite or not g['fotky'] or not g['datum']:
            continue
        cil, best = None, 0.0
        gd = date.fromisoformat(g['datum'])
        for z in zavody:
            if z.get('fotky') or abs((date.fromisoformat(z['datum']) - gd).days) > 7:
                continue
            a, b = norm(z['nazev']), norm(g['nazev'])
            score = 1.0 if (a in b or b in a) else SequenceMatcher(None, a, b).ratio()
            if score > best:
                cil, best = z, score
        if best < 0.6:
            cil = None
            stejne = [z for z in zavody if z['datum'] == g['datum'] and not z.get('fotky') and z.get('typ') != 'vyhodnoceni']
            if len(stejne) == 1:
                cil = stejne[0]
        if cil is not None and not cil['fotky']:
            cil['fotky'] = [{'url': f, 'fotograf': g['fotograf']} for f in g['fotky']]
            cil['stare_adresy'] += [x for x in (g['node'], g['cesta']) if x]
        else:
            zavody.append({'klic': g['cesta'] or g['node'], 'nazev': g['nazev'], 'datum': g['datum'], 'typ': 'vyhodnoceni', 'bodovany': False,
                           'fotky': [{'url': f, 'fotograf': g['fotograf']} for f in g['fotky']],
                           'stare_adresy': [x for x in (g['node'], g['cesta']) if x]})
        pouzite.add(id(g))

    sjednotit_nazvy(zavody)
    vysledek = {}
    for z in zavody:
        k = (z['nazev'], z['datum'], z.get('typ', 'zavod'))
        if k in vysledek:
            sloucit(vysledek[k], z)
        else:
            vysledek[k] = z
    zavody = list(vysledek.values())
    for z in zavody:
        z['stare_adresy'] = sorted(set(a for a in z['stare_adresy'] if a and a != z.get('klic')))
    zavody.sort(key=lambda z: z['datum'])

    data = {'zdroj': BASE, 'zavody': zavody, 'rocniky': rocniky}
    os.makedirs(os.path.dirname(out) or '.', exist_ok=True)
    with open(out, 'w', encoding='utf-8') as f:
        json.dump(data, f, ensure_ascii=False, indent=1)

    # Přehled pro kontrolu.
    radky = ['# Přehled převodu', '', '| Rok | Závodů | S výsledky | S fotkami | Fotek |', '|---|---|---|---|---|']
    for rok in ROKY:
        zz = [z for z in zavody if z['datum'].startswith(str(rok))]
        if zz:
            radky.append(f"| {rok} | {len(zz)} | {sum(1 for z in zz if z.get('vysledky_odkazy') or z.get('vysledky_soubory'))} | "
                         f"{sum(1 for z in zz if z.get('fotky'))} | {sum(len(z.get('fotky', [])) for z in zz)} |")
    bez = [z for z in zavody if z.get('typ') != 'vyhodnoceni' and z['datum'] < date.today().isoformat() and not (z.get('vysledky_odkazy') or z.get('vysledky_soubory'))]
    radky += ['', f'Galerií celkem: {len({id(g) for g in galerie.values()})}', '', '## Proběhlé závody bez výsledků', '']
    radky += [f"- {z['datum']} {z['nazev']}" for z in bez] or ['- žádné']
    jednou = sorted({z['nazev'] for z in zavody if z.get('typ') != 'vyhodnoceni'} - {n for n in {z['nazev'] for z in zavody} if sum(1 for z in zavody if z['nazev'] == n) > 1})
    radky += ['', '## Názvy, které se objevily jen jednou (zkontrolovat, jestli nejde o přejmenovaný závod)', '']
    radky += [f'- {n}' for n in jednou] or ['- žádné']
    radky += ['', '## Akce jen s fotkami (založí se jako „Vyhodnocení / jiná akce“)', '']
    radky += [f"- {z['datum']} {z['nazev']} ({len(z['fotky'])} fotek)" for z in zavody if z.get('typ') == 'vyhodnoceni'] or ['- žádné']
    with open(os.path.join(os.path.dirname(out) or '.', 'prehled.md'), 'w', encoding='utf-8') as f:
        f.write('\n'.join(radky) + '\n')
    print('\n'.join(radky))


if __name__ == '__main__':
    main(sys.argv[1], sys.argv[2])
