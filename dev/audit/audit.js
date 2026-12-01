// Audit testovacího webu: projde všechny stránky webu, hlásí chyby a dělá snímky.
// Spouští se z GitHub Actions (workflow audit-webu.yml): node dev/audit/audit.js https://www.pension48.cz/bp/
const { chromium } = require('playwright');
const fs = require('fs');
const START = process.argv[2] || 'https://www.pension48.cz/bp/';
const OUT = process.argv[3] || 'audit-vystup';
const MAX = 250;
const base = new URL(START);
fs.mkdirSync(OUT + '/snimky', { recursive: true });

const inSite = (u) => { try { const x = new URL(u, START); return x.host === base.host && x.pathname.startsWith(base.pathname); } catch (e) { return false; } };
const norm = (u) => { const x = new URL(u, START); x.hash = ''; return x.toString(); };
const slug = (u) => (new URL(u).pathname.replace(base.pathname, '').replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '') || 'uvod').slice(0, 80);

(async () => {
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1366, height: 900 }, userAgent: 'BP-audit (Playwright)' });
  const queue = [norm(START)], seen = new Set(queue), pages = [], external = new Map(), files = new Map();
  while (queue.length && pages.length < MAX) {
    const url = queue.shift();
    const p = await ctx.newPage();
    const rec = { url, console: [], failed: [], php: [], notes: [] };
    p.on('console', (m) => { if (['error', 'warning'].includes(m.type())) rec.console.push(m.type() + ': ' + m.text().slice(0, 300)); });
    p.on('pageerror', (e) => rec.console.push('js: ' + String(e).slice(0, 300)));
    p.on('response', (r) => { if (r.status() >= 400) rec.failed.push(r.status() + ' ' + r.url()); });
    p.on('requestfailed', (r) => rec.failed.push('FAIL ' + r.url() + ' ' + (r.failure() || {}).errorText));
    let resp;
    const t0 = Date.now();
    try { resp = await p.goto(url, { waitUntil: 'load', timeout: 45000 }); } catch (e) { rec.notes.push('nenačteno: ' + e.message.split('\n')[0]); }
    rec.ms = Date.now() - t0;
    rec.status = resp ? resp.status() : 0;
    rec.cache = resp ? resp.headers()['x-bp-cache'] || '' : '';
    const ct = resp ? resp.headers()['content-type'] || '' : '';
    if (!ct.includes('text/html')) { rec.type = ct; pages.push(rec); await p.close(); continue; }
    const info = await p.evaluate(() => {
      const html = document.documentElement.outerHTML;
      const php = (html.match(/(<b>)?(Warning|Notice|Deprecated|Fatal error|Parse error)(<\/b>)?:[^<\n]{0,200}/g) || []).slice(0, 5);
      const imgs = [...document.images].filter((i) => i.complete && i.naturalWidth === 0 && i.src).map((i) => i.src);
      const links = [...document.querySelectorAll('a[href]')].map((a) => a.href);
      const emptyLinks = [...document.querySelectorAll('a')].filter((a) => !a.getAttribute('href') || a.getAttribute('href') === '#').length;
      return { title: document.title, h1: (document.querySelector('h1') || {}).textContent || '', php, imgs, links, emptyLinks,
        noAlt: [...document.images].filter((i) => !i.hasAttribute('alt')).length,
        text: (document.querySelector('main') || document.body).innerText.length };
    });
    Object.assign(rec, { title: info.title, h1: info.h1.trim().slice(0, 100), php: info.php, brokenImgs: info.imgs, emptyLinks: info.emptyLinks, noAlt: info.noAlt, textLen: info.text });
    if (!info.h1) rec.notes.push('chybí nadpis h1');
    if (info.text < 80) rec.notes.push('skoro prázdná stránka');
    for (const l of info.links) {
      if (/^(mailto|tel|javascript):/.test(l)) continue;
      if (inSite(l)) {
        const n = norm(l);
        if (/wp-admin|wp-login|\/feed\/?$/.test(n)) continue;
        if (/\.(pdf|xlsx?|csv|docx?|zip|jpe?g|png|webp|ics)(\?|$)/i.test(n)) { if (!files.has(n)) files.set(n, url); continue; }
        if (!seen.has(n)) { seen.add(n); queue.push(n); }
      } else if (/^https?:/.test(l) && !external.has(l)) external.set(l, url);
    }
    // mobil: přetékání do strany
    await p.setViewportSize({ width: 390, height: 844 });
    await p.waitForTimeout(200);
    const over = await p.evaluate(() => {
      const w = document.documentElement.clientWidth, bad = [];
      document.querySelectorAll('body *').forEach((el) => { const r = el.getBoundingClientRect(); if (r.right > w + 2 && r.width > 0 && getComputedStyle(el).position !== 'fixed' && !el.closest('.tbl,.sp-vp,[style*="overflow"]')) bad.push(el.tagName.toLowerCase() + (el.className && typeof el.className === 'string' ? '.' + el.className.split(' ')[0] : '')); });
      return { sw: document.documentElement.scrollWidth, w, bad: [...new Set(bad)].slice(0, 5) };
    });
    if (over.sw > over.w + 2) rec.notes.push('mobil: stránka přetéká do strany (' + over.sw + ' px) ' + over.bad.join(', '));
    if (pages.length < 40) {
      await p.screenshot({ path: `${OUT}/snimky/${slug(url)}-mobil.png`, fullPage: true });
      await p.setViewportSize({ width: 1366, height: 900 });
      await p.screenshot({ path: `${OUT}/snimky/${slug(url)}-desktop.png`, fullPage: true });
    }
    pages.push(rec);
    await p.close();
    console.log(pages.length, rec.status, url);
  }

  // soubory a externí odkazy: jen stav
  const req = ctx.request, check = async (u) => { try { let r = await req.head(u, { timeout: 20000, maxRedirects: 5 }); if (r.status() >= 400) r = await req.get(u, { timeout: 20000 }); return r.status(); } catch (e) { return 'chyba: ' + e.message.split('\n')[0].slice(0, 80); } };
  const fileRes = [], extRes = [];
  for (const [u, from] of files) fileRes.push({ u, from, s: await check(u) });
  for (const [u, from] of [...external].slice(0, 150)) extRes.push({ u, from, s: await check(u) });

  // funkce: menu, hledání v pořadí, galerie, iCal
  const fx = [];
  const p = await ctx.newPage();
  await p.setViewportSize({ width: 390, height: 844 });
  await p.goto(START);
  try { await p.click('.menu-toggle', { timeout: 5000 }); await p.waitForTimeout(300); fx.push('hamburger menu: ' + ((await p.isVisible('nav.main a')) ? 'OK' : 'menu se neotevřelo')); } catch (e) { fx.push('hamburger menu: tlačítko nenalezeno'); }
  await p.setViewportSize({ width: 1366, height: 900 });
  const por = [...seen].find((u) => /\/poradi\/\d{4}/.test(u));
  if (por) {
    await p.goto(por);
    const inp = await p.$('[data-standings] input');
    if (inp) { await inp.fill('nov'); await p.waitForTimeout(2500); fx.push('hledání v pořadí (' + por + '): ' + ((await p.$$('#results tr')).length - 1) + ' řádků pro „nov“; ' + ((await p.textContent('#results')) || '').slice(0, 120).replace(/\s+/g, ' ')); }
    else fx.push('hledání v pořadí: formulář nenalezen na ' + por);
  } else fx.push('stránka pořadí nenalezena');
  const gal = pages.find((r) => /zavod/.test(r.url) && r.status === 200);
  for (const r of pages.filter((r) => /\/zavod\//.test(r.url)).slice(0, 30)) {
    await p.goto(r.url);
    const a = await p.$('[data-gallery] a');
    if (a) { await a.click(); await p.waitForTimeout(800); const ok = await p.evaluate(() => { const lb = document.getElementById('lb'); const i = lb && lb.querySelector('img'); return lb && !lb.hidden && i && i.naturalWidth > 0; }); fx.push('galerie (' + r.url + '): ' + (ok ? 'OK' : 'fotka se neotevřela')); break; }
  }
  try { const r = await req.get(new URL('terminovka.ics', START).toString()); const t = await r.text(); fx.push('iCal terminovka.ics: ' + r.status() + ', událostí ' + (t.match(/BEGIN:VEVENT/g) || []).length); } catch (e) { fx.push('iCal: ' + e.message); }
  for (const path of ['vysledky/', 'poradi/', 'pravidla/', 'node/219', 'neexistujici-stranka-xyz/']) {
    try { const r = await req.get(new URL(path, START).toString(), { maxRedirects: 0 }); fx.push('/' + path + ' → ' + r.status() + ' ' + (r.headers().location || '')); } catch (e) { fx.push('/' + path + ': ' + e.message.slice(0, 80)); }
  }
  await b.close();

  fs.writeFileSync(OUT + '/audit.json', JSON.stringify({ START, pages, fileRes, extRes, fx }, null, 1));
  let md = `# Audit ${START}\n\nProjito stránek: ${pages.length}${queue.length ? ' (limit, zbývá ' + queue.length + ')' : ''}\n\n## Funkce\n` + fx.map((x) => '- ' + x).join('\n') + '\n\n## Stránky s problémem\n';
  for (const r of pages) {
    const probs = [];
    if (r.status !== 200) probs.push('HTTP ' + r.status);
    probs.push(...r.php.map((x) => 'PHP: ' + x), ...r.console.slice(0, 5), ...r.failed.slice(0, 5).map((x) => 'načtení: ' + x), ...(r.brokenImgs || []).slice(0, 3).map((x) => 'rozbitý obrázek ' + x), ...r.notes);
    if (r.ms > 4000) probs.push('pomalé: ' + r.ms + ' ms (cache: ' + r.cache + ')');
    if (probs.length) md += `\n### ${r.url}\n` + probs.map((x) => '- ' + x).join('\n') + '\n';
  }
  md += '\n## Soubory (PDF, XLS…)\n' + fileRes.filter((x) => x.s !== 200).map((x) => `- ${x.s} ${x.u} (z ${x.from})`).join('\n') + `\n(celkem ${fileRes.length}, v pořádku ${fileRes.filter((x) => x.s === 200).length})\n`;
  md += '\n## Externí odkazy s chybou\n' + extRes.filter((x) => !(x.s >= 200 && x.s < 400)).map((x) => `- ${x.s} ${x.u} (z ${x.from})`).join('\n') + `\n(celkem ${extRes.length})\n`;
  md += '\n## Všechny stránky\n' + pages.map((r) => `- ${r.status} ${r.ms} ms ${r.cache} ${r.url} — ${r.title || r.type || ''}`).join('\n') + '\n';
  fs.writeFileSync(OUT + '/audit.md', md);
  console.log('hotovo');
})();
