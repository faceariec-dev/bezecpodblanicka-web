#!/usr/bin/env python3
"""Chybějící galerie ze starého webu (spouští workflow doplnit-galerie.yml).

  galerie.py vyber <nový import.json> <starý import.json> <od data> <výstup.json>
      závody od data, které mají v novém stažení víc fotek než v předchozím
  galerie.py stahni <výběr.json> <složka>      stáhne fotky (starý web musí být v /etc/hosts)
  galerie.py posli <výběr.json> <složka> <adresa nového webu>   pošle je na nový web (BP_TOKEN)
"""
import base64, json, os, sys, time, urllib.parse, urllib.request
from concurrent.futures import ThreadPoolExecutor

UA = {'User-Agent': 'bp-galerie/1.0'}


def soubor(url, slozka):
    p = urllib.parse.urlparse(url).path.lstrip('/')
    return os.path.join(slozka, urllib.parse.unquote(p))


def klic(z):
    return (z['nazev'], z['datum'])


def vyber(novy, stary, od, vystup):
    n = json.load(open(novy))['zavody']
    s = {klic(z): len(z.get('fotky', [])) for z in json.load(open(stary))['zavody']}
    out = [z for z in n if z['datum'] >= od and len(z.get('fotky', [])) > s.get(klic(z), 0)]
    for z in out:
        print(f"{z['datum']} {z['nazev']}: {s.get(klic(z), 0)} → {len(z['fotky'])} fotek")
    json.dump(out, open(vystup, 'w'), ensure_ascii=False)


def stahni(vyber_json, slozka):
    import ssl
    ctx = ssl.create_default_context()
    ctx.check_hostname, ctx.verify_mode = False, ssl.CERT_NONE

    def jedna(url):
        cil = soubor(url, slozka)
        if os.path.exists(cil):
            return
        os.makedirs(os.path.dirname(cil), exist_ok=True)
        for pokus in range(4):
            try:
                with urllib.request.urlopen(urllib.request.Request(url, headers=UA), timeout=90, context=ctx) as r:
                    open(cil, 'wb').write(r.read())
                return
            except Exception as e:  # noqa: BLE001
                print('  znovu', url, e, flush=True)
                time.sleep(2 * (pokus + 1))
        print('  NESTAŽENO', url, flush=True)

    urls = [f['url'] for z in json.load(open(vyber_json)) for f in z.get('fotky', [])]
    with ThreadPoolExecutor(8) as ex:
        list(ex.map(jedna, urls))
    print('Staženo', sum(os.path.exists(soubor(u, slozka)) for u in urls), 'z', len(urls))


def posli(vyber_json, slozka, cil):
    token = os.environ['BP_TOKEN']
    info = json.loads(urllib.request.urlopen(urllib.request.Request(cil.rstrip('/') + '/wp-json/', headers=UA), timeout=60).read())
    if '/bp/v1/prenos/galerie' not in info.get('routes', {}):
        raise SystemExit('Nový web zatím neumí přijmout galerie (nahrajte nejdřív plugin).')
    cil = info['home'].rstrip('/')
    nove = 0
    for z in json.load(open(vyber_json)):
        zav = {k: v for k, v in z.items() if k not in ('fotky', 'vysledky_soubory')}
        pred = nove
        for i, f in enumerate(z['fotky']):
            p = soubor(f['url'], slozka)
            if not os.path.exists(p):
                continue
            body = json.dumps({'zavod': zav, 'poradi': i, 'fotka': {'url': f['url'], 'fotograf': f.get('fotograf', ''),
                               'data': base64.b64encode(open(p, 'rb').read()).decode()}}).encode()
            req = urllib.request.Request(cil + '/wp-json/bp/v1/prenos/galerie', data=body, method='POST',
                                         headers={**UA, 'Content-Type': 'application/json', 'X-BP-Token': token})
            for pokus in range(4):
                try:
                    r = json.loads(urllib.request.urlopen(req, timeout=180).read())
                    nove += 1 if r.get('nova') else 0
                    break
                except urllib.error.HTTPError as e:
                    raise SystemExit(f'Odmítnuto: {e.code} {e.read()[:300]!r}')
                except Exception as e:  # noqa: BLE001
                    print('  znovu', e, flush=True)
                    time.sleep(3 * (pokus + 1))
        print(f"{z['datum']} {z['nazev']}: {len(z['fotky'])} fotek, nově doplněno {nove - pred}", flush=True)
    print('Nových fotek na webu:', nove)


def prehled(root):
    """Vypíše všechny stránky galerií a výpis /fotogalerie/2026 (diagnostika)."""
    import re
    from bs4 import BeautifulSoup
    for dp, _, fs in os.walk(root):
        for fn in fs:
            p = os.path.join(dp, fn)
            try:
                s = BeautifulSoup(open(p, encoding='utf-8', errors='ignore').read(), 'lxml')
            except Exception:  # noqa: BLE001
                continue
            cls = s.body.get('class', []) if s.body else []
            t = (s.title.get_text() if s.title else '').split('|')[0].strip()
            if any('fotogalerie' in c for c in cls) or re.search(r'desít|nevekl|velíš|posvíc|senohr|lyžař|vyhodno', t, re.I):
                n = len(s.select('a.colorbox, .field-name-field-fotografie a'))
                imgs = len(s.select('#block-system-main img'))
                print(f'{os.path.relpath(p, root)} | {t} | {[c for c in cls if c.startswith("node-type")]} | odkazů {n} | obrázků {imgs}')
    fg = os.path.join(root, 'fotogalerie')
    for fn in sorted(os.listdir(fg)) if os.path.isdir(fg) else []:
        if fn.startswith('2026'):
            s = BeautifulSoup(open(os.path.join(fg, fn), encoding='utf-8', errors='ignore').read(), 'lxml')
            print('VÝPIS', fn, [a.get_text(strip=True) + ' ' + a['href'] for a in s.select('.view-fotogalerie a[href]')][:60])


def kontrola(root, novy_json):
    """Pro každý proběhlý závod bez fotek hledá na starém webu stránky se stejným názvem a obrázky."""
    import re, unicodedata
    from bs4 import BeautifulSoup

    def norm(t):
        return re.sub(r'[^a-z0-9]+', ' ', unicodedata.normalize('NFKD', t).encode('ascii', 'ignore').decode().lower()).strip()

    stranky = []
    for dp, _, fs in os.walk(root):
        for fn in fs:
            p = os.path.join(dp, fn)
            try:
                s = BeautifulSoup(open(p, encoding='utf-8', errors='ignore').read(), 'lxml')
            except Exception:  # noqa: BLE001
                continue
            t = (s.title.get_text() if s.title else '').split('|')[0].strip()
            main = s.select_one('#block-system-main') or s
            imgs = [i.get('src', '') for i in main.select('img') if 'sites/default/files' in i.get('src', '')]
            links = [a['href'] for a in main.select('a[href]') if re.search(r'\.(jpe?g|png)$', a['href'], re.I)]
            text = main.get_text(' ', strip=True)
            stranky.append((os.path.relpath(p, root), t, norm(t), len(set(imgs + links)), text[:4000]))
    zavody = [z for z in json.load(open(novy_json))['zavody'] if not z.get('fotky') and z['datum'] < '2026-12-28']
    for z in sorted(zavody, key=lambda z: z['datum']):
        n, rok = norm(z['nazev']), z['datum'][:4]
        kand = [(p, t, c) for p, t, nt, c, tx in stranky if c > 0 and (n in nt or nt in n) and nt and (rok in p or rok in t or rok in tx)]
        print(f"{z['datum']} {z['nazev']}: " + ('; '.join(f'{p} „{t}“ {c} obr.' for p, t, c in kand[:5]) or 'nic'))


if __name__ == '__main__':
    {'vyber': vyber, 'stahni': stahni, 'posli': posli, 'prehled': prehled, 'kontrola': kontrola}[sys.argv[1]](*sys.argv[2:])
