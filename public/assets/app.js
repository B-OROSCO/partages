// Partages : interface (sans bibliothèque). Parle à l'API PHP dans api/index.php.
'use strict';
{
const $ = s => document.querySelector(s);
const $$ = s => [...document.querySelectorAll(s)];
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

const S = { user: null, cats: { recette: [], astuce: [] }, reasons: [], editeur: '', contact: '', view: 'all', t: '', q: '', cat: '', reg: '', circle: 0, posts: [], more: false, circles: [], cur: null, serves: 0 };

/* ---------- API ---------- */
async function api(a, body, params) {
  const qs = new URLSearchParams(Object.assign({ a }, params || {}));
  const opt = { credentials: 'same-origin', headers: {} };
  if (body !== undefined) { opt.method = 'POST'; opt.headers['Content-Type'] = 'application/json'; opt.headers['X-Partages'] = '1'; opt.body = JSON.stringify(body); }
  let r, d;
  try { r = await fetch('api/index.php?' + qs, opt); } catch (e) { throw new Error('Pas de connexion au serveur.'); }
  try { d = await r.json(); } catch (e) { throw new Error('Réponse inattendue du serveur (' + r.status + ').'); }
  if (!r.ok) {
    if (r.status === 401 && a !== 'login') { S.user = null; navAuth(); }
    throw new Error(d.erreur || 'Erreur ' + r.status);
  }
  return d;
}

/* ---------- Illustrations par catégorie (quand la fiche n'a pas de photo) ---------- */
const ART = { 'Entrées': ['#3f5a2a', '#e2ecd6'], 'Soupes': ['#b8742a', '#f8e6c8'], 'Plats mijotés': ['#c3242f', '#f6d9c9'], 'Plats': ['#c3242f', '#f6d9c9'], 'Légumes': ['#3f5a2a', '#e2ecd6'], 'Desserts': ['#e3a91e', '#fdf0cf'], 'Gâteaux': ['#e3a91e', '#fdf0cf'], 'Conserves': ['#7a2a4f', '#f3dde6'], 'Boissons': ['#2f4858', '#dbe6ec'], 'Cuisine': ['#2f4858', '#dbe6ec'], 'Maison': ['#5a6b7a', '#e6ebef'], 'Jardin': ['#3f5a2a', '#e2ecd6'], 'Couture': ['#7a2a4f', '#f3dde6'], 'Bricolage': ['#5a6b7a', '#e6ebef'], 'Santé douce': ['#9a5b13', '#f7e8d2'] };
const GLYPH = {
  pot: c => `<ellipse cx="80" cy="64" rx="38" ry="8" fill="${c}" opacity=".35"/><path d="M42 38h76v14a24 24 0 0 1-24 24H66a24 24 0 0 1-24-24z" fill="${c}"/><rect x="36" y="34" width="88" height="7" rx="3" fill="${c}"/><rect x="28" y="40" width="14" height="5" rx="2" fill="${c}"/><rect x="118" y="40" width="14" height="5" rx="2" fill="${c}"/><path d="M66 26c-4-5 4-8 0-14M80 26c-4-5 4-8 0-14M94 26c-4-5 4-8 0-14" stroke="${c}" stroke-width="3" fill="none" stroke-linecap="round" opacity=".6"/>`,
  bowl: c => `<ellipse cx="80" cy="70" rx="40" ry="7" fill="${c}" opacity=".3"/><path d="M38 40h84a42 30 0 0 1-84 0z" fill="${c}"/><ellipse cx="80" cy="40" rx="42" ry="7" fill="#fff" opacity=".35"/><path d="M110 18l-20 22" stroke="${c}" stroke-width="5" stroke-linecap="round"/>`,
  tart: c => `<ellipse cx="80" cy="62" rx="46" ry="9" fill="${c}" opacity=".35"/><path d="M36 50l8 10h72l8-10z" fill="${c}"/><ellipse cx="80" cy="50" rx="44" ry="10" fill="${c}"/><g fill="#fff" opacity=".55"><ellipse cx="62" cy="49" rx="10" ry="3.5"/><ellipse cx="82" cy="47" rx="10" ry="3.5"/><ellipse cx="100" cy="50" rx="10" ry="3.5"/><ellipse cx="72" cy="54" rx="10" ry="3"/><ellipse cx="92" cy="54" rx="10" ry="3"/></g>`,
  jar: c => `<ellipse cx="80" cy="76" rx="30" ry="5" fill="${c}" opacity=".3"/><rect x="56" y="26" width="48" height="50" rx="10" fill="${c}"/><rect x="58" y="16" width="44" height="12" rx="3" fill="#fff" stroke="${c}" stroke-width="3"/><rect x="64" y="44" width="32" height="16" rx="3" fill="#fff" opacity=".85"/>`,
  pan: c => `<ellipse cx="70" cy="66" rx="40" ry="7" fill="${c}" opacity=".3"/><ellipse cx="70" cy="48" rx="36" ry="16" fill="${c}"/><ellipse cx="70" cy="45" rx="29" ry="10" fill="#fff" opacity=".2"/><rect x="104" y="43" width="42" height="9" rx="4" fill="${c}"/>`,
  bottle: c => `<rect x="62" y="22" width="30" height="54" rx="8" fill="${c}"/><rect x="68" y="12" width="18" height="12" rx="3" fill="${c}"/><rect x="66" y="38" width="22" height="22" rx="3" fill="#fff" opacity=".8"/>`,
  leaf: c => `<path d="M80 78V40" stroke="${c}" stroke-width="4"/><path d="M80 52c-18 0-30-12-30-30 18 0 30 12 30 30zM80 44c16 0 26-10 26-26-16 0-26 10-26 26z" fill="${c}"/><ellipse cx="80" cy="78" rx="36" ry="6" fill="${c}" opacity=".35"/>`,
  cup: c => `<ellipse cx="78" cy="74" rx="34" ry="6" fill="${c}" opacity=".3"/><path d="M50 30h56v20a28 24 0 0 1-56 0z" fill="${c}"/><path d="M106 36c12 0 12 18 0 18" stroke="${c}" stroke-width="5" fill="none"/><path d="M68 22c-3-4 3-6 0-10M84 22c-3-4 3-6 0-10" stroke="${c}" stroke-width="3" fill="none" stroke-linecap="round" opacity=".6"/>`,
  needle: c => `<circle cx="80" cy="50" r="24" fill="${c}"/><path d="M60 40q20 10 40 0M60 50q20 10 40 0M60 60q20 10 40 0" stroke="#fff" stroke-width="2" fill="none" opacity=".5"/><path d="M104 70l30-44" stroke="${c}" stroke-width="3"/>`,
};
const KIND = { 'Entrées': 'leaf', 'Soupes': 'bowl', 'Plats mijotés': 'pot', 'Plats': 'pot', 'Légumes': 'leaf', 'Desserts': 'tart', 'Gâteaux': 'tart', 'Conserves': 'jar', 'Boissons': 'cup', 'Cuisine': 'pan', 'Maison': 'bottle', 'Jardin': 'leaf', 'Couture': 'needle', 'Bricolage': 'bottle', 'Santé douce': 'cup' };
function art(p) {
  if (p.photo) return `<img class="art" src="${esc(p.photo)}" alt="" loading="lazy">`;
  const [c, b] = ART[p.cat] || ART.Cuisine;
  return `<svg class="art" viewBox="0 0 160 100" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><rect width="160" height="100" fill="${b}"/><circle cx="130" cy="18" r="30" fill="#fff" opacity=".35"/>${(GLYPH[KIND[p.cat]] || GLYPH.pan)(c)}</svg>`;
}
const heart = on => `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7.5-4.6-9.6-9.2C.9 8.3 3 4.5 6.6 4.5c2.1 0 3.6 1.2 5.4 3.2 1.8-2 3.3-3.2 5.4-3.2 3.6 0 5.7 3.8 4.2 7.3C19.5 16.4 12 21 12 21z" fill="${on ? '#c3242f' : 'none'}" stroke="#c3242f" stroke-width="2"/></svg>`;
const tags = p => `<span class="tag ${p.type === 'recette' ? 'r' : ''}">${p.type === 'recette' ? 'Recette' : 'Astuce'}</span>${p.circle ? `<span class="tag p">${esc(p.circle.name)}</span>` : ''}${p.status === 'hidden' ? '<span class="tag w">Masquée, en attente de modération</span>' : ''}`;

/* ---------- Liste des fiches ---------- */
function fillFilters(regions) {
  const cats = S.t ? S.cats[S.t] : [...S.cats.recette, ...S.cats.astuce];
  if (!cats.includes(S.cat)) S.cat = '';
  $('#cat').innerHTML = '<option value="">Toutes les catégories</option>' + cats.map(c => `<option ${c === S.cat ? 'selected' : ''}>${esc(c)}</option>`).join('');
  if (regions) $('#reg').innerHTML = '<option value="">Toutes les régions</option>' + regions.map(r => `<option ${r === S.reg ? 'selected' : ''}>${esc(r)}</option>`).join('');
  const sel = $('#circ');
  sel.hidden = !S.circles.length;
  sel.innerHTML = '<option value="0">Public et cercles</option>' + S.circles.map(c => `<option value="${c.id}" ${c.id === S.circle ? 'selected' : ''}>Cercle : ${esc(c.name)}</option>`).join('');
}
let seq = 0;
async function load(append) {
  const my = ++seq;
  const params = { type: S.t, cat: S.cat, region: S.reg, q: S.q, offset: append ? S.posts.length : 0 };
  if (S.circle) params.circle = S.circle;
  if (S.view === 'fav') params.fav = 1;
  if (S.view === 'mine') params.mine = 1;
  try {
    const d = await api('posts', undefined, params);
    if (my !== seq) return;
    S.posts = append ? S.posts.concat(d.posts) : d.posts;
    S.more = d.more;
    fillFilters(d.regions);
    render();
  } catch (e) { $('#status').textContent = e.message; }
}
function render() {
  const n = S.posts.length;
  const filt = S.q || S.t || S.cat || S.reg || S.circle;
  $('#status').textContent = n ? `${n}${S.more ? '+' : ''} fiche${n > 1 ? 's' : ''}${filt ? ' trouvée' + (n > 1 ? 's' : '') : ''}` : '';
  $('#grid').innerHTML = n ? S.posts.map(p => `<article class="card">${S.user ? `<button class="fav" data-fav="${p.id}" aria-label="${p.fav ? 'Retirer des' : 'Ajouter aux'} favoris">${heart(p.fav)}</button>` : ''}
    <a href="#fiche-${p.id}">${art(p)}<div class="cb"><div>${tags(p)}</div><h3>${esc(p.title)}</h3><div class="by">transmise par ${esc(p.by)}</div>
    <div class="meta">${esc(p.cat)}${p.region ? ' · ' + esc(p.region) : ''}${p.time ? ' · ' + esc(p.time) : ''}</div></div></a></article>`).join('')
    : `<div class="empty">${S.view === 'fav' ? "Aucun favori pour l'instant. Touchez le cœur d'une fiche pour la garder ici." : S.view === 'mine' ? "Vous n'avez encore rien partagé. Touchez « Partager » pour recueillir une première recette." : filt ? 'Aucune fiche ne correspond. Essayez un autre mot ou retirez un filtre.' : 'Aucune fiche pour le moment. Soyez le premier à partager une recette de famille !'}</div>`;
  $('#more').hidden = !S.more;
}

/* ---------- Panneau (fiche, formulaires) ---------- */
let lastFocus = null;
function openPanel(html, label) {
  if (!$('#ov').classList.contains('on')) lastFocus = document.activeElement;
  $('#panel').innerHTML = html;
  $('#ov').setAttribute('aria-label', label || 'Fenêtre');
  $('#ov').classList.add('on');
  document.body.style.overflow = 'hidden';
  const f = $('#panel [autofocus]') || $('#panel .x');
  f && f.focus();
}
function closePanel() {
  $('#ov').classList.remove('on');
  document.body.style.overflow = '';
  S.cur = null;
  if (location.hash) history.replaceState(null, '', location.pathname + location.search);
  lastFocus && lastFocus.focus && lastFocus.focus();
}
const X = '<button class="x" data-close aria-label="Fermer">×</button>';
let toastT;
function toast(m) { const t = $('#toast'); t.textContent = m; t.classList.add('on'); clearTimeout(toastT); toastT = setTimeout(() => t.classList.remove('on'), 3500); }
const fmt = n => { const r = Math.round(n * 100) / 100; return r.toLocaleString('fr-FR', { maximumFractionDigits: 2 }); };

async function openPost(id) {
  try {
    const d = await api('post', undefined, { id });
    S.cur = d.post; S.serves = d.post.serves || 0;
    drawPost();
  } catch (e) { toast(e.message); if (location.hash) history.replaceState(null, '', location.pathname); }
}
function drawPost() {
  const p = S.cur, k = p.serves ? S.serves / p.serves : 1;
  const canEdit = p.mine || isMod();
  openPanel(`${art(p)}<div class="pb">${X}${tags(p)}<span class="tag">${esc(p.cat)}</span>
  <h2>${esc(p.title)}</h2><div class="by">transmise par ${esc(p.by)}${p.region ? ', ' + esc(p.region) : ''}</div>
  ${p.author ? `<div class="meta">Partagée par ${esc(p.author)}</div>` : ''}
  ${p.story ? `<div class="story">« ${esc(p.story)} »</div>` : ''}
  ${p.cat === 'Santé douce' ? '<div class="warn"><strong>À savoir :</strong> un remède de grand-mère ne remplace pas un avis médical.</div>' : ''}
  ${p.type === 'recette' ? `<div class="cols"><div><h3>Ingrédients</h3>${p.serves ? `<div class="serv"><button data-s="-1" aria-label="Moins de portions">−</button><strong>${S.serves} portion${S.serves > 1 ? 's' : ''}</strong><button data-s="1" aria-label="Plus de portions">+</button></div>` : ''}
  <ul class="ing">${p.ingredients.map(i => `<li><label><input type="checkbox"><span>${i.q ? `<span class="q">${fmt(i.q * k)}${i.u ? ' ' + esc(i.u) : ''}</span> ` : ''}${esc(i.l)}</span></label></li>`).join('')}</ul></div>
  <div><h3>Préparation${p.time ? ` <span class="meta">· ${esc(p.time)}</span>` : ''}</h3>${p.steps.length ? `<ol class="steps">${p.steps.map(s => `<li>${esc(s)}</li>`).join('')}</ol>` : '<p class="meta">Pas d\'étapes détaillées.</p>'}</div></div>`
    : `<p class="body">${esc(p.body)}</p>`}
  <div class="row">${S.user ? `<button class="btn main" data-fav="${p.id}">${p.fav ? 'Dans mes favoris' : 'Ajouter aux favoris'}</button>` : '<button class="btn main" data-login>Se connecter pour garder en favori</button>'}
  <button class="btn" data-copy>Copier le lien</button>
  ${canEdit ? `<button class="btn" data-edit="${p.id}">Modifier</button><button class="btn ghost" data-del="${p.id}">Supprimer</button>` : ''}
  ${S.user && !p.mine ? '<span id="rep"><button class="btn ghost" data-rep>Signaler</button></span>' : ''}</div></div>`, p.title);
}

/* ---------- Formulaire de fiche ---------- */
function parseIng(line) {
  const m = line.trim().match(/^(\d+(?:[.,]\d+)?|\d+\/\d+)\s*(kg|g|mg|l|cl|ml|dl|c\. ?à ?s\.?|c\. ?à ?c\.?|cuillères?(?: à (?:soupe|café))?|pincées?|tasses?|verres?|bols?|tranches?|gousses?|brins?|sachets?|noix|noisettes?)?\s+(.*)$/i);
  if (!m) return { q: 0, u: '', l: line.trim() };
  let q = m[1].includes('/') ? m[1].split('/').reduce((a, b) => a / b) : parseFloat(m[1].replace(',', '.'));
  return { q, u: m[2] || '', l: m[3] };
}
const ingLine = i => (i.q ? fmt(i.q) + ' ' : '') + (i.u ? i.u + ' ' : '') + i.l;
function postForm(p) {
  if (!S.user) return authForm('Connectez-vous pour partager une recette ou une astuce.');
  const t = p ? p.type : (localStorage.getItem('px-type') || 'recette');
  const vis = p && p.circle ? p.circle.id : 0;
  openPanel(`<div class="pb">${X}<h2>${p ? 'Modifier la fiche' : 'Partager'}</h2><p class="meta">Une recette ou une astuce, avec la personne qui vous l'a transmise.</p>
  <form id="pf" class="f" novalidate>
  <div class="radios" role="radiogroup" aria-label="Type"><label><input type="radio" name="type" value="recette" ${t === 'recette' ? 'checked' : ''}>Recette</label><label><input type="radio" name="type" value="astuce" ${t === 'astuce' ? 'checked' : ''}>Astuce</label></div>
  <div><label for="ft">Titre</label><input id="ft" name="title" required maxlength="90" placeholder="Ex. : Gratin dauphinois de Mamie" value="${esc(p?.title)}" autofocus></div>
  <div class="two"><div><label for="fb">Transmise par</label><input id="fb" name="by" required maxlength="60" placeholder="Mamie Jeanne" value="${esc(p?.by)}"></div><div><label for="fr">Région</label><input id="fr" name="region" maxlength="40" placeholder="Savoie" value="${esc(p?.region)}"></div><div><label for="fc">Catégorie</label><select id="fc" name="cat"></select></div></div>
  <div><label for="fs">L'histoire derrière <small>Une anecdote, une occasion, un geste qu'on n'oublie pas.</small></label><textarea id="fs" name="story" maxlength="800">${esc(p?.story)}</textarea></div>
  <div id="rx"><div class="two"><div><label for="fti">Durée</label><input id="fti" name="time" maxlength="30" placeholder="1 h 30" value="${esc(p?.time)}"></div><div><label for="fsv">Portions</label><input id="fsv" name="serves" type="number" min="1" max="50" value="${p?.serves || 4}"></div></div>
  <div style="margin-top:16px"><label for="fi">Ingrédients <small>Un par ligne, ex. « 200 g farine » ou « 3 œufs ».</small></label><textarea id="fi" name="ing">${esc((p?.ingredients || []).map(ingLine).join('\n'))}</textarea></div>
  <div style="margin-top:16px"><label for="fst">Étapes <small>Une par ligne.</small></label><textarea id="fst" name="steps">${esc((p?.steps || []).join('\n'))}</textarea></div></div>
  <div id="tx"><label for="fx">L'astuce</label><textarea id="fx" name="body" maxlength="2000">${esc(p?.body)}</textarea></div>
  <div><span class="lbl">Photo <small>Facultatif. Réduite automatiquement avant l'envoi.</small></span><div id="thumb">${p?.photo ? `<img class="thumb" src="${esc(p.photo)}" alt="">` : ''}</div>
  <input id="fp" type="file" accept="image/*" aria-label="Choisir une photo"> ${p?.photo ? '<button type="button" class="btn small ghost" id="noPhoto">Retirer la photo</button>' : ''}</div>
  <div><span class="lbl">Qui peut la voir ?</span><div class="radios"><label><input type="radio" name="vis" value="0" ${!vis ? 'checked' : ''}>Tout le monde</label>
  ${S.circles.map(c => `<label><input type="radio" name="vis" value="${c.id}" ${vis === c.id ? 'checked' : ''}>${esc(c.name)}</label>`).join('')}</div>
  ${S.circles.length ? '' : '<small class="meta">Pour réserver une fiche à votre famille, créez d\'abord un cercle (menu Cercles).</small>'}</div>
  <p id="err" class="err" hidden></p>
  <div class="row" style="margin-top:0"><button class="btn main" type="submit">${p ? 'Enregistrer' : 'Publier'}</button><button class="btn ghost" type="button" data-close>Annuler</button></div></form></div>`, 'Partager');
  const F = $('#pf');
  const sync = () => {
    const ty = F.type.value;
    $('#rx').hidden = ty !== 'recette'; $('#tx').hidden = ty !== 'astuce';
    const cur = F.cat.value || p?.cat;
    F.cat.innerHTML = S.cats[ty].map(c => `<option ${c === cur ? 'selected' : ''}>${esc(c)}</option>`).join('');
    try { localStorage.setItem('px-type', ty); } catch (e) {}
  };
  sync();
  F.addEventListener('change', e => { if (e.target.name === 'type') sync(); });
  let photo; // undefined = inchangée, '' = retirée, data:… = nouvelle
  $('#fp').addEventListener('change', async e => {
    const f = e.target.files[0]; if (!f) return;
    try { photo = await shrink(f); $('#thumb').innerHTML = `<img class="thumb" src="${photo}" alt="">`; }
    catch (err) { photo = undefined; toast('Cette image ne peut pas être lue. Essayez une photo JPEG ou PNG.'); }
  });
  $('#noPhoto')?.addEventListener('click', () => { photo = ''; $('#thumb').innerHTML = ''; });
  F.addEventListener('submit', async e => {
    e.preventDefault();
    const v = n => (F[n]?.value || '').trim(), ty = F.type.value;
    const miss = [!v('title') && 'le titre', !v('by') && 'qui l’a transmise', ty === 'astuce' && !v('body') && 'le texte de l’astuce', ty === 'recette' && !v('ing') && 'les ingrédients'].filter(Boolean);
    if (miss.length) return showErr('Il manque ' + miss.join(', ') + '.');
    const body = { id: p?.id || 0, type: ty, title: v('title'), by: v('by'), region: v('region'), cat: v('cat'), story: v('story'), circle: +F.vis.value || 0 };
    if (ty === 'recette') { body.time = v('time'); body.serves = +v('serves') || 4; body.ingredients = v('ing').split('\n').filter(s => s.trim()).map(parseIng); body.steps = v('steps').split('\n').map(s => s.trim()).filter(Boolean); }
    else body.body = v('body');
    if (photo !== undefined) body.photo = photo;
    const btn = F.querySelector('[type=submit]'); btn.disabled = true;
    try {
      const d = await api('save_post', body);
      S.cur = d.post; S.serves = d.post.serves || 0;
      history.replaceState(null, '', '#fiche-' + d.post.id);
      drawPost(); load(); toast(p ? 'Fiche enregistrée.' : 'Fiche publiée. Merci pour ce partage !');
    } catch (err) { showErr(err.message); btn.disabled = false; }
  });
}
function showErr(m) { const e = $('#err'); if (e) { e.hidden = false; e.textContent = m; e.scrollIntoView({ block: 'nearest' }); } }
function shrink(file) {
  return new Promise((ok, ko) => {
    const url = URL.createObjectURL(file), im = new Image();
    im.onload = () => {
      const s = Math.min(1, 1280 / Math.max(im.width, im.height)), c = document.createElement('canvas');
      c.width = Math.round(im.width * s); c.height = Math.round(im.height * s);
      const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(im, 0, 0, c.width, c.height);
      URL.revokeObjectURL(url); ok(c.toDataURL('image/jpeg', 0.8));
    };
    im.onerror = () => { URL.revokeObjectURL(url); ko(new Error('image')); };
    im.src = url;
  });
}

/* ---------- Comptes ---------- */
const isMod = () => S.user && (S.user.role === 'moderator' || S.user.role === 'admin');
function navAuth() {
  $$('[data-auth]').forEach(b => b.hidden = !S.user);
  $('#nMod').hidden = !isMod();
  $('#nAccount').textContent = S.user ? S.user.name : 'Se connecter';
  if (!S.user && S.view !== 'all') setView('all');
}
function authForm(msg, tab) {
  tab = tab || 'login';
  openPanel(`<div class="pb">${X}<h2>${tab === 'login' ? 'Se connecter' : 'Créer un compte'}</h2>${msg ? `<p class="meta">${esc(msg)}</p>` : ''}
  <div class="tabs"><button data-tab="login" aria-pressed="${tab === 'login'}">J'ai un compte</button><button data-tab="register" aria-pressed="${tab === 'register'}">Je m'inscris</button></div>
  <form id="af" class="f" novalidate>
  ${tab === 'register' ? '<div><label for="an">Prénom ou nom d\'affichage</label><input id="an" name="name" maxlength="60" autocomplete="nickname" autofocus></div>' : ''}
  <div><label for="ae">E-mail</label><input id="ae" name="email" type="email" autocomplete="email" ${tab === 'login' ? 'autofocus' : ''}></div>
  <div><label for="ap">Mot de passe${tab === 'register' ? ' <small>10 caractères minimum. Une petite phrase est plus facile à retenir.</small>' : ''}</label><input id="ap" name="password" type="password" autocomplete="${tab === 'login' ? 'current-password' : 'new-password'}"></div>
  ${tab === 'register' ? '<label class="check"><input type="checkbox" name="consent"> <span>J\'ai lu la <a href="#" data-legal>page de confidentialité</a> et je partage uniquement des contenus que j\'ai le droit de publier.</span></label>' : ''}
  <p id="err" class="err" hidden></p>
  <div class="row" style="margin-top:0"><button class="btn main" type="submit">${tab === 'login' ? 'Se connecter' : 'Créer mon compte'}</button></div></form></div>`, 'Connexion');
  $('#af').addEventListener('submit', async e => {
    e.preventDefault();
    const F = e.target, body = { email: F.email.value, password: F.password.value };
    if (tab === 'register') { body.name = F.name.value; body.consent = F.consent.checked; }
    try {
      const d = await api(tab, body);
      S.user = d.user; navAuth(); closePanel(); await loadCircles(); load();
      toast(tab === 'login' ? `Bonjour ${S.user.name} !` : 'Compte créé. Bienvenue !');
    } catch (err) { showErr(err.message); }
  });
}
function accountPanel() {
  if (!S.user) return authForm();
  const u = S.user;
  openPanel(`<div class="pb">${X}<h2>Mon compte</h2><p class="meta">${esc(u.email)}${u.role !== 'user' ? ' · ' + (u.role === 'admin' ? 'administrateur' : 'modérateur') : ''}</p>
  <form id="nf" class="f"><div><label for="nn">Nom d'affichage</label><input id="nn" name="name" maxlength="60" value="${esc(u.name)}"></div><div><button class="btn">Enregistrer le nom</button></div></form>
  <h3>Changer de mot de passe</h3>
  <form id="pw" class="f"><div class="two"><div><label for="po">Mot de passe actuel</label><input id="po" name="old" type="password" autocomplete="current-password"></div><div><label for="pn">Nouveau (10 caractères min.)</label><input id="pn" name="new" type="password" autocomplete="new-password"></div></div><div><button class="btn">Changer</button></div></form>
  ${u.role === 'admin' ? `<h3>Rôles</h3><form id="rf" class="f"><div class="two"><div><label for="re">E-mail du membre</label><input id="re" name="email" type="email"></div><div><label for="rr">Rôle</label><select id="rr" name="role"><option value="moderator">Modérateur</option><option value="user">Membre</option><option value="admin">Administrateur</option></select></div></div><div><button class="btn">Attribuer</button></div></form>` : ''}
  <h3>Supprimer mon compte</h3><p class="meta">Vos fiches, photos et favoris sont effacés définitivement.</p>
  <form id="df" class="f"><div><label for="dp">Mot de passe pour confirmer</label><input id="dp" name="password" type="password" autocomplete="current-password"></div><div><button class="btn ghost">Supprimer définitivement</button></div></form>
  <p id="err" class="err" hidden></p>
  <div class="row"><button class="btn main" data-logout>Se déconnecter</button></div></div>`, 'Mon compte');
  const on = (id, fn) => $(id).addEventListener('submit', async e => { e.preventDefault(); try { await fn(e.target); } catch (err) { showErr(err.message); } });
  on('#nf', async F => { S.user = (await api('profile', { name: F.name.value })).user; navAuth(); toast('Nom enregistré.'); });
  on('#pw', async F => { await api('password', { old: F.old.value, new: F.new.value }); F.reset(); toast('Mot de passe changé.'); });
  if ($('#rf')) on('#rf', async F => { await api('role', { email: F.email.value, role: F.role.value }); F.reset(); toast('Rôle attribué.'); });
  on('#df', async F => { await api('delete_me', { password: F.password.value }); S.user = null; S.circles = []; navAuth(); closePanel(); load(); toast('Compte supprimé.'); });
}

/* ---------- Cercles familiaux ---------- */
async function loadCircles() {
  if (!S.user) { S.circles = []; return; }
  try { S.circles = (await api('circles')).circles; } catch (e) { S.circles = []; }
  fillFilters();
}
function circlesPanel() {
  openPanel(`<div class="pb">${X}<h2>Cercles familiaux</h2><p class="meta">Un cercle réunit une famille : les fiches qui lui sont réservées ne sont visibles que de ses membres. Pour inviter quelqu'un, donnez-lui le code du cercle.</p>
  ${S.circles.length ? `<ul class="list" style="margin-top:16px">${S.circles.map(c => `<li><h3 style="margin:0 0 6px">${esc(c.name)}</h3>
    <p class="meta" style="margin:0 0 10px">${c.count} membre${c.count > 1 ? 's' : ''} : ${c.members.map(m => esc(m.name) + (m.role === 'keeper' ? ' (gardien)' : '')).join(', ')}</p>
    <div class="radios" style="align-items:center">Code : <span class="code">${esc(c.code)}</span><button class="btn small" data-ccopy="${esc(c.code)}">Copier</button>
    ${c.keeper ? `<button class="btn small ghost" data-cnew="${c.id}">Nouveau code</button>` : ''}<button class="btn small ghost" data-cview="${c.id}">Voir ses fiches</button><button class="btn small ghost" data-cleave="${c.id}">Quitter</button></div></li>`).join('')}</ul>` : '<p>Vous ne faites encore partie d\'aucun cercle.</p>'}
  <h3>Créer un cercle</h3><form id="cc" class="f" style="margin-top:0"><div class="two"><div><label for="cn">Nom</label><input id="cn" name="name" maxlength="60" placeholder="Famille Martin"></div><div style="align-self:end"><button class="btn main">Créer</button></div></div></form>
  <h3>Rejoindre un cercle</h3><form id="cj" class="f" style="margin-top:0"><div class="two"><div><label for="cd">Code reçu</label><input id="cd" name="code" maxlength="9" placeholder="ABCD-2345" autocapitalize="characters"></div><div style="align-self:end"><button class="btn">Rejoindre</button></div></div></form>
  <p id="err" class="err" hidden></p></div>`, 'Cercles');
  const on = (id, a, key, msg) => $(id).addEventListener('submit', async e => { e.preventDefault(); try { S.circles = (await api(a, { [key]: e.target[key].value })).circles; fillFilters(); circlesPanel(); toast(msg); } catch (err) { showErr(err.message); } });
  on('#cc', 'circle_create', 'name', 'Cercle créé. Partagez son code avec votre famille.');
  on('#cj', 'circle_join', 'code', 'Bienvenue dans le cercle !');
}
async function circleAction(a, id, msg) {
  try { S.circles = (await api(a, { id })).circles; fillFilters(); circlesPanel(); toast(msg); if (a === 'circle_leave') { if (S.circle === id) S.circle = 0; load(); } }
  catch (e) { toast(e.message); }
}

/* ---------- Modération ---------- */
async function modPanel() {
  let items = [];
  try { items = (await api('reports')).items; } catch (e) { return toast(e.message); }
  openPanel(`<div class="pb">${X}<h2>Modération</h2><p class="meta">Une fiche signalée 3 fois est masquée en attendant votre décision.</p>
  ${items.length ? `<ul class="list" style="margin-top:16px">${items.map(i => `<li><a href="#fiche-${i.id}"><strong>${esc(i.title)}</strong></a> ${i.status === 'hidden' ? '<span class="tag w">masquée</span>' : ''}
    <ul class="meta">${i.reports.map(r => `<li>${esc(r.reason)}${r.note ? ' : ' + esc(r.note) : ''} (${esc(r.created.slice(0, 10))})</li>`).join('')}</ul>
    <div class="radios"><button class="btn small" data-mod="${i.id}" data-d="keep">Garder en ligne</button><button class="btn small main" data-mod="${i.id}" data-d="remove">Retirer</button></div></li>`).join('')}</ul>` : '<p>Aucun signalement en attente.</p>'}</div>`, 'Modération');
}

function legalPanel() {
  openPanel(`<div class="pb">${X}<h2>Confidentialité et mentions légales</h2>
  ${S.editeur ? `<p><strong>Éditeur du site :</strong> ${esc(S.editeur)}</p>` : ''}
  <p>Partages conserve uniquement ce qu'il faut pour fonctionner : votre e-mail et votre nom d'affichage, votre mot de passe sous forme chiffrée, les fiches et photos que vous publiez, vos favoris et vos cercles. Rien n'est revendu ni utilisé pour de la publicité. Un seul cookie technique garde votre connexion.</p>
  <p>Les fiches publiques sont visibles de tous. Les fiches réservées à un cercle ne sont visibles que de ses membres. Vous pouvez modifier ou supprimer vos fiches à tout moment, et supprimer votre compte depuis « Mon compte » : tout ce qui vous concerne est alors effacé.</p>
  <p>En publiant, vous gardez vos droits sur vos textes et photos et autorisez leur affichage sur le site. Ne publiez que des contenus que vous avez le droit de partager, et la photo d'une personne seulement avec son accord.</p>
  <p>Les astuces « santé » sont des savoirs de famille : elles ne remplacent pas un avis médical.</p>
  ${S.contact ? `<p>Pour toute demande sur vos données : <a href="mailto:${esc(S.contact)}">${esc(S.contact)}</a></p>` : ''}</div>`, 'Confidentialité');
}

/* ---------- Événements ---------- */
function setView(v) {
  S.view = v;
  $$('[data-view]').forEach(b => b.setAttribute('aria-pressed', b.dataset.view === v));
  load();
}
document.addEventListener('click', async e => {
  const b = e.target.closest('button, a[data-legal]');
  if (!b) { if (e.target.id === 'ov') closePanel(); return; }
  const d = b.dataset;
  if (d.legal !== undefined) { e.preventDefault(); return legalPanel(); }
  if (d.close !== undefined) return closePanel();
  if (d.view) return setView(d.view);
  if (d.t !== undefined) { S.t = d.t; $$('.seg button').forEach(x => x.setAttribute('aria-pressed', x === b)); fillFilters(); return load(); }
  if (d.fav) {
    const id = +d.fav, p = S.posts.find(x => x.id === id) || (S.cur && S.cur.id === id ? S.cur : null);
    const on = !(p && p.fav);
    try {
      await api('fav', { id, on });
      S.posts.forEach(x => { if (x.id === id) x.fav = on; });
      if (S.cur && S.cur.id === id) { S.cur.fav = on; drawPost(); }
      if (S.view === 'fav' && !on) S.posts = S.posts.filter(x => x.id !== id);
      render();
    } catch (err) { toast(err.message); }
    return;
  }
  if (d.s) { S.serves = Math.min(50, Math.max(1, S.serves + +d.s)); return drawPost(); }
  if (d.edit) return postForm(S.cur);
  if (d.del) {
    if (b.dataset.sure !== '1') { b.dataset.sure = '1'; b.textContent = 'Confirmer la suppression'; b.classList.add('main'); return; }
    try { await api('delete_post', { id: +d.del }); closePanel(); load(); toast('Fiche supprimée.'); } catch (err) { toast(err.message); }
    return;
  }
  if (d.copy !== undefined) {
    const url = location.origin + location.pathname + '#fiche-' + S.cur.id;
    try { await navigator.clipboard.writeText(url); toast('Lien copié.'); } catch (err) { toast(url); }
    return;
  }
  if (d.rep !== undefined) {
    $('#rep').innerHTML = `<select id="rm" aria-label="Motif" style="min-height:44px;border-radius:10px;border:2px solid var(--line);background:var(--paper);padding:0 10px">${S.reasons.map(r => `<option>${esc(r)}</option>`).join('')}</select> <button class="btn" data-rs>Envoyer le signalement</button>`;
    return;
  }
  if (d.rs !== undefined) {
    try { await api('report', { id: S.cur.id, reason: $('#rm').value }); $('#rep').innerHTML = '<span class="meta">Merci, les modérateurs vont regarder.</span>'; } catch (err) { toast(err.message); }
    return;
  }
  if (d.login !== undefined) return authForm();
  if (d.tab) return authForm('', d.tab);
  if (d.logout !== undefined) { try { await api('logout', {}); } catch (err) {} S.user = null; S.circles = []; navAuth(); closePanel(); fillFilters(); load(); return toast('À bientôt !'); }
  if (d.ccopy) { try { await navigator.clipboard.writeText(d.ccopy); toast('Code copié.'); } catch (err) { toast(d.ccopy); } return; }
  if (d.cnew) return circleAction('circle_code', +d.cnew, 'Nouveau code créé : l\'ancien ne fonctionne plus.');
  if (d.cleave) {
    if (b.dataset.sure !== '1') { b.dataset.sure = '1'; b.textContent = 'Confirmer : quitter'; return; }
    return circleAction('circle_leave', +d.cleave, 'Vous avez quitté le cercle.');
  }
  if (d.cview) { S.circle = +d.cview; closePanel(); fillFilters(); return setView('all'); }
  if (d.mod) { try { await api('moderate', { id: +d.mod, decision: d.d }); toast(d.d === 'keep' ? 'Fiche gardée en ligne.' : 'Fiche retirée.'); modPanel(); load(); } catch (err) { toast(err.message); } return; }
  if (b.id === 'nNew') return postForm();
  if (b.id === 'nAccount') return accountPanel();
  if (b.id === 'nCircles') return circlesPanel();
  if (b.id === 'nMod') return modPanel();
  if (b.id === 'nLegal') return legalPanel();
  if (b.closest('#more')) return load(true);
});
document.addEventListener('keydown', e => { if (e.key === 'Escape' && $('#ov').classList.contains('on')) closePanel(); });
let qT;
$('#q').addEventListener('input', e => { clearTimeout(qT); qT = setTimeout(() => { S.q = e.target.value.trim(); load(); }, 250); });
$('#cat').addEventListener('change', e => { S.cat = e.target.value; load(); });
$('#reg').addEventListener('change', e => { S.reg = e.target.value; load(); });
$('#circ').addEventListener('change', e => { S.circle = +e.target.value; load(); });
function route() { const m = location.hash.match(/^#fiche-(\d+)$/); if (m) openPost(+m[1]); }
window.addEventListener('hashchange', route);

/* ---------- Démarrage ---------- */
(async () => {
  try {
    const d = await api('session');
    if (!d.installed) {
      $('#status').innerHTML = 'Partages n\'est pas encore installé sur ce serveur. Ouvrez <a href="api/install.php">la page d\'installation</a>.';
      return;
    }
    Object.assign(S, { user: d.user, cats: d.cats, reasons: d.reasons, editeur: d.editeur, contact: d.contact });
    navAuth();
    await loadCircles();
    fillFilters();
    await load();
    route();
  } catch (e) {
    $('#status').textContent = 'Le serveur ne répond pas (' + e.message + '). Partages a besoin de PHP 7.4 ou plus.';
  }
})();
}
