/* Encaixa — imagens: foto de perfil, logo, fotos do trabalho e projetos em destaque.
   Envio real (com barra de progresso), visualização em tela cheia e edição: legenda, girar,
   substituir, mudar a ordem e excluir. Com a API, os arquivos vão para o armazenamento do servidor
   (pasta storage ou S3); no modo demonstração ficam no navegador.
   Carregado antes do script principal: as funções usam S, D, DB, useApi, esc… só quando chamadas. */
(function () {
  'use strict';
  var MAX_ITENS = 30;

  /* ---------- endereços seguros ---------- */
  function lcSafeImg(u) {
    u = String(u || '');
    if (/^api\/img\.php\?k=[A-Za-z0-9%._\-]+&e=\d+&s=[a-f0-9]{32}$/.test(u)) return u;
    if (/^uploads\/encaixa\/\d{4}\/\d{2}\/[a-f0-9]{32}\.(jpg|png)$/.test(u)) return u;
    if (/^data:image\/(jpeg|png|webp);base64,[A-Za-z0-9+\/=]+$/.test(u)) return u;
    if (/^https:\/\/[^\s"'<>()\\]+$/.test(u)) return u;
    return '';
  }
  function lcFotoDe(p) { return p ? lcSafeImg(p.fotoUrl || p.logoUrl || '') : ''; }
  function lcBg(u) { u = lcSafeImg(u); return u ? 'background-image:url(&quot;' + esc(u) + '&quot;);background-size:cover;background-position:center' : ''; }
  function temImg(f) { return !!(f && lcSafeImg(f.u)); }
  function lcTileStyle(f) {
    var bg = lcBg(f && f.u); if (bg) return bg;
    var c1 = /^#[0-9a-f]{6}$/i.test((f && f.c1) || '') ? f.c1 : '#D9D2EC', c2 = /^#[0-9a-f]{6}$/i.test((f && f.c2) || '') ? f.c2 : '#B9A9E3';
    return 'background:linear-gradient(135deg,' + c1 + ',' + c2 + ')';
  }
  function lcPhotoBox(url, nome, quadrado, acao) {
    var u = lcSafeImg(url);
    return '<span class="lc-photo' + (quadrado ? ' sq' : '') + (u && acao ? ' zoom' : '') + '"' + (u && acao ? ' role="button" tabindex="0" title="Ver em tamanho maior" onclick="' + acao + '"' : '') + '>' +
      (u ? '<img src="' + esc(u) + '" alt="">' : esc(lcIni(nome || ''))) + '</span>';
  }
  function lcFileBtn(txt, onchange, cls, multi) {
    return '<label class="smallbtn' + (cls ? ' ' + cls : '') + ' lc-file">' + txt + '<input type="file" accept="image/jpeg,image/png,image/webp,image/*"' + (multi ? ' multiple' : '') + ' onchange="' + onchange + '"></label>';
  }

  /* ---------- preparo e envio ---------- */
  function lerImagem(file, max, q, png) {
    return new Promise(function (res, rej) {
      if (!file) return rej(new Error('Escolha uma imagem.'));
      if (file.type && !/^image\//i.test(file.type)) return rej(new Error('"' + (file.name || 'arquivo') + '" não é uma imagem.'));
      if (file.size > 25 * 1024 * 1024) return rej(new Error('Imagem grande demais (máximo 25 MB).'));
      var url = URL.createObjectURL(file), img = new Image();
      img.onload = function () {
        var k = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight)), w = Math.max(1, Math.round(img.naturalWidth * k)), h = Math.max(1, Math.round(img.naturalHeight * k));
        var c = document.createElement('canvas'); c.width = w; c.height = h; var x = c.getContext('2d');
        if (!png) { x.fillStyle = '#fff'; x.fillRect(0, 0, w, h); }
        x.drawImage(img, 0, 0, w, h); URL.revokeObjectURL(url);
        var type = png ? 'image/png' : 'image/jpeg';
        c.toBlob(function (b) { b ? res({ blob: b, canvas: c, type: type }) : rej(new Error('Não foi possível preparar a imagem.')); }, type, q);
      };
      img.onerror = function () { URL.revokeObjectURL(url); rej(new Error('Não foi possível abrir "' + (file.name || 'a imagem') + '". Use JPG ou PNG.')); };
      img.src = url;
    });
  }
  /** envia e devolve {key, url}. No modo demonstração: {key:'', url:dataURL} */
  function lcUpload(file, kind, onProg) {
    var grande = kind === 'trabalho' || kind === 'projeto', png = kind === 'logo' && file && file.type === 'image/png';
    return lerImagem(file, useApi ? (grande ? 1600 : 640) : (grande ? 900 : 256), useApi ? 0.85 : 0.72, png).then(function (r) {
      if (!useApi) { if (onProg) onProg(1); return { key: '', url: r.canvas.toDataURL(r.type, 0.72) }; }
      return new Promise(function (res, rej) {
        var fd = new FormData(); fd.append('kind', kind); fd.append('file', r.blob, 'imagem.' + (r.type === 'image/png' ? 'png' : 'jpg'));
        var x = new XMLHttpRequest(); x.open('POST', API_BASE + '?r=upload/image');
        var h = apiHeaders(); Object.keys(h).forEach(function (n) { x.setRequestHeader(n, h[n]); });
        x.upload.onprogress = function (e) { if (e.lengthComputable && onProg) onProg(e.loaded / e.total); };
        x.onload = function () {
          var j; try { j = JSON.parse(x.responseText); } catch (e) { j = { error: x.status === 413 ? 'Imagem grande demais para o servidor.' : 'Resposta inválida do servidor (HTTP ' + x.status + ').' }; }
          if (x.status >= 200 && x.status < 300 && !j.error) res({ key: j.key, url: j.url });
          else rej(new Error(friendlyErr(j.error || ('Erro ' + x.status))));
        };
        x.onerror = function () { rej(new Error('Sem conexão com o servidor. Tente de novo.')); };
        x.send(fd);
      });
    });
  }
  /** gira 90° no sentido horário. API: gera arquivo novo no servidor. Demonstração: no navegador. */
  function girar(key, url) {
    if (useApi) return api('upload/rotate', { key: key, graus: 90 }).then(function (j) { return { key: j.key, url: j.url }; });
    return new Promise(function (res, rej) {
      var img = new Image();
      img.onload = function () {
        var c = document.createElement('canvas'); c.width = img.naturalHeight; c.height = img.naturalWidth; var x = c.getContext('2d');
        x.translate(c.width, 0); x.rotate(Math.PI / 2); x.drawImage(img, 0, 0);
        res({ key: '', url: c.toDataURL('image/jpeg', 0.8) });
      };
      img.onerror = function () { rej(new Error('Não foi possível girar esta imagem.')); };
      img.src = url;
    });
  }

  /* ---------- barra de progresso (fora do render) ---------- */
  function progresso(titulo) {
    var el = document.createElement('div'); el.className = 'lc-prog'; el.setAttribute('role', 'status');
    el.innerHTML = '<div class="lc-prog-t"></div><div class="lc-prog-bar"><i></i></div>';
    document.body.appendChild(el);
    var t = el.querySelector('.lc-prog-t'), bar = el.querySelector('i');
    var api_ = {
      set: function (txt, p) { t.textContent = txt; bar.style.width = Math.round(Math.max(0.03, Math.min(1, p)) * 100) + '%'; },
      fim: function () { el.classList.add('out'); setTimeout(function () { el.remove(); }, 300); }
    };
    api_.set(titulo, 0.03);
    return api_;
  }
  function erro(e) { toast('⚠️', esc((e && e.message) || String(e)), 'err'); }
  function eu() { return D.workers.find(function (x) { return x.id === S.activeW; }); }
  function salvarFotos(w, fotos) {
    var lista = fotos.map(function (f) { var o = {}; Object.keys(f).forEach(function (k) { if (!(useApi && k === 'u')) o[k] = f[k]; }); return o; });
    return DB.updateWorker(w.id, { fotos: lista }).then(refresh);
  }

  /* ---------- editor (Meu perfil) ---------- */
  function lcPortfolioEditor(w) {
    var F = w.fotos || [], n = F.length;
    var h = '<div class="block lc-port"><h4>📷 Fotos do trabalho</h4><p class="pp">Mostre serviços que você já fez. Toque numa foto para ver, escrever legenda, girar, trocar ou mudar a ordem.</p><div class="ptiles">';
    F.forEach(function (f, idx) {
      if (f.t === 'projeto') return;
      var sem = !temImg(f);
      h += '<button type="button" class="ptile' + (sem ? ' lc-sem' : '') + '" style="' + lcTileStyle(f) + '" onclick="app.lbAbrir(' + idx + ',true)" aria-label="' + esc(f.l || 'Foto do trabalho') + '">' +
        (sem ? '<span class="lc-sem-tx"><span>Sem foto</span><b>enviar</b></span>' : '') + (f.l ? '<span class="lc-cap">' + esc(f.l) + '</span>' : '') + '</button>';
    });
    h += (n < MAX_ITENS ? '<label class="padd lc-file lc-drop" ondragover="event.preventDefault();this.classList.add(\'on\')" ondragleave="this.classList.remove(\'on\')" ondrop="app.soltarFotos(event,this)"><span style="font-size:22px">＋</span>adicionar fotos<small>ou arraste aqui</small><input type="file" accept="image/jpeg,image/png,image/webp,image/*" multiple onchange="app.upTrabalho(this)"></label>' : '') +
      '</div><div class="lc-port-rod"><input id="pf-leg" class="lc-leg" placeholder="Legenda das próximas fotos (opcional) — ex.: reboco de fachada" maxlength="80"><span class="lc-count">' + n + ' de ' + MAX_ITENS + '</span></div></div>';

    h += '<div class="block lc-port"><h4>⭐ Projetos em destaque</h4><p class="pp">Obras ou serviços de que você se orgulha: título, o que foi feito e uma foto.</p>';
    var P = F.map(function (f, i) { return { f: f, i: i }; }).filter(function (x) { return x.f.t === 'projeto'; });
    if (P.length) h += '<div class="lc-projs">' + P.map(function (x) {
      var sem = !temImg(x.f);
      return '<div class="lc-proj"><button type="button" class="lc-proj-img' + (sem ? ' lc-sem' : '') + '" style="' + lcTileStyle(x.f) + '" onclick="app.lbAbrir(' + x.i + ',true)" aria-label="Ver foto do projeto">' + (sem ? '<span class="lc-sem-tx">Sem foto</span>' : '') + '</button>' +
        '<div class="lc-proj-tx"><b>' + esc(x.f.l || 'Projeto') + '</b>' + (x.f.d ? '<span>' + esc(x.f.d) + '</span>' : '') + '</div>' +
        '<div class="lc-proj-act"><button class="smallbtn" onclick="app.pjToggle(true,' + x.i + ')">Editar</button><button class="smallbtn" onclick="app.removeFoto(' + x.i + ')">Excluir</button></div></div>';
    }).join('') + '</div>';
    if (S.pjOpen) {
      var ed = S.pjEdit != null ? F[S.pjEdit] : null;
      h += '<div class="lc-projform"><h5>' + (ed ? 'Editar projeto' : 'Novo projeto') + '</h5><div class="fgrid"><div class="fitem wide"><label>Título *</label><input id="pj-tit" maxlength="80" value="' + esc(ed ? ed.l || '' : '') + '" placeholder="Ex.: Galpão industrial — alvenaria e reboco"></div>' +
        '<div class="fitem wide"><label>O que você fez</label><textarea id="pj-desc" rows="3" maxlength="400" placeholder="Função, tamanho da obra, período…">' + esc(ed ? ed.d || '' : '') + '</textarea></div>' +
        '<div class="fitem wide"><label>Foto' + (ed && temImg(ed) ? ' (deixe em branco para manter a atual)' : ' *') + '</label><input id="pj-file" type="file" accept="image/jpeg,image/png,image/webp,image/*"></div></div>' +
        '<div class="factions"><span class="ferr" id="pj-err"></span><button class="cancelbtn" onclick="app.pjToggle(false)">Cancelar</button><button class="fsave" onclick="app.salvarProjeto()">' + (ed ? 'Salvar projeto' : 'Adicionar projeto') + '</button></div></div>';
    } else if (n < MAX_ITENS) h += '<button class="smallbtn pri" onclick="app.pjToggle(true)">＋ Adicionar projeto</button>';
    return h + '</div>';
  }

  /* ---------- galeria (perfil visto pela empresa) ---------- */
  function lcGalleryHTML(w) {
    var F = (w.fotos || []).map(function (f, i) { return { f: f, i: i }; }).filter(function (x) { return temImg(x.f); });
    var T = F.filter(function (x) { return x.f.t !== 'projeto'; }), P = F.filter(function (x) { return x.f.t === 'projeto'; }), h = '';
    var abrir = function (i) { return ' onclick="app.lbAbrir(' + i + ',false,\'' + esc(w.id) + '\')"'; };
    if (P.length) h += '<div class="kpisec" style="margin:14px 0 6px">Projetos em destaque</div><div class="lc-projs">' + P.map(function (x) {
      return '<div class="lc-proj"><button type="button" class="lc-proj-img"' + abrir(x.i) + ' style="' + lcTileStyle(x.f) + '" aria-label="Ver foto do projeto"></button><div class="lc-proj-tx"><b>' + esc(x.f.l || 'Projeto') + '</b>' + (x.f.d ? '<span>' + esc(x.f.d) + '</span>' : '') + '</div></div>';
    }).join('') + '</div>';
    if (T.length) h += '<div class="kpisec" style="margin:14px 0 6px">Fotos do trabalho</div><div class="ptiles">' + T.map(function (x) {
      return '<button type="button" class="ptile"' + abrir(x.i) + ' style="' + lcTileStyle(x.f) + '" aria-label="' + esc(x.f.l || 'Foto do trabalho') + '">' + (x.f.l ? '<span class="lc-cap">' + esc(x.f.l) + '</span>' : '') + '</button>';
    }).join('') + '</div>';
    return h;
  }
  function lcThumbs(w) { return (w.fotos || []).filter(temImg).slice(0, 4); }

  /* ---------- visualizador em tela cheia ---------- */
  var LB = null;   // {wid, idx, dono, lista:[índices], editLeg}
  function lbLista(w, dono) {
    var F = w.fotos || [], out = [];
    F.forEach(function (f, i) { if (dono || temImg(f)) out.push(i); });
    return out;
  }
  function lbRender() {
    var el = document.getElementById('lc-lb');
    if (!LB) { if (el) el.remove(); document.body.classList.remove('lc-lb-on'); return; }
    var w = D.workers.find(function (x) { return x.id === LB.wid; });
    if (!w) { LB = null; return lbRender(); }
    if (LB.perfil) return lbPerfil(el, w);
    var lista = lbLista(w, LB.dono);
    if (!lista.length) { LB = null; return lbRender(); }
    var pos = lista.indexOf(LB.idx); if (pos < 0) { pos = Math.min(lista.length - 1, Math.max(0, LB.pos || 0)); LB.idx = lista[pos]; }
    LB.pos = pos;
    var f = w.fotos[LB.idx], u = lcSafeImg(f.u), proj = f.t === 'projeto', tot = lista.length;
    if (!el) { el = document.createElement('div'); el.id = 'lc-lb'; el.setAttribute('role', 'dialog'); el.setAttribute('aria-modal', 'true'); document.body.appendChild(el); }
    document.body.classList.add('lc-lb-on');
    var h = '<div class="lc-lb-top"><span>' + (pos + 1) + ' de ' + tot + (proj ? ' · Projeto' : '') + '</span><button class="lc-lb-x" onclick="app.lbFechar()" aria-label="Fechar">✕</button></div>' +
      '<div class="lc-lb-stage">' + (tot > 1 ? '<button class="lc-lb-nav prev" onclick="app.lbIr(-1)" aria-label="Anterior">‹</button>' : '') +
      (u ? '<img src="' + esc(u) + '" alt="' + esc(f.l || '') + '">' : '<div class="lc-lb-vazio">Esta foto é só um exemplo, sem imagem.<br>' + (LB.dono ? 'Envie a foto real do serviço.' : '') + '</div>') +
      (tot > 1 ? '<button class="lc-lb-nav next" onclick="app.lbIr(1)" aria-label="Próxima">›</button>' : '') + '</div>' +
      '<div class="lc-lb-info">';
    if (LB.dono && LB.editLeg) {
      h += '<div class="lc-lb-leg"><input id="lb-leg" maxlength="80" value="' + esc(f.l || '') + '" placeholder="' + (proj ? 'Título do projeto' : 'Legenda (ex.: reboco de fachada)') + '"><button class="smallbtn pri" onclick="app.lbSalvarLeg()">Salvar</button><button class="smallbtn" onclick="app.lbLeg(false)">Cancelar</button></div>';
    } else {
      h += (f.l ? '<b>' + esc(f.l) + '</b>' : (LB.dono ? '<span class="lc-lb-dim">Sem legenda</span>' : '')) + (proj && f.d ? '<p>' + esc(f.d) + '</p>' : '');
    }
    h += '</div>';
    if (LB.dono) {
      var semMover = lista.length < 2;
      h += '<div class="lc-lb-acts">' +
        '<button onclick="app.lbLeg(true)"><span>✎</span>' + (proj ? 'Título' : 'Legenda') + '</button>' +
        (u ? '<button onclick="app.lbGirar()"><span>↻</span>Girar</button>' : '') +
        '<label class="lc-file"><span>⇄</span>' + (u ? 'Trocar' : 'Enviar foto') + '<input type="file" accept="image/jpeg,image/png,image/webp,image/*" onchange="app.lbTrocar(this)"></label>' +
        (semMover ? '' : '<button onclick="app.lbMover(-1)" ' + (pos === 0 ? 'disabled' : '') + '><span>←</span>Mover</button><button onclick="app.lbMover(1)" ' + (pos === tot - 1 ? 'disabled' : '') + '><span>→</span>Mover</button>') +
        '<button class="del" onclick="app.lbExcluir()"><span>🗑</span>Excluir</button></div>';
    }
    el.innerHTML = h;
    var inp = document.getElementById('lb-leg'); if (inp) { inp.focus(); inp.onkeydown = function (e) { if (e.key === 'Enter') app.lbSalvarLeg(); }; }
  }
  function lbPerfil(el, w) {
    var u = lcSafeImg(w.fotoUrl);
    if (!u) { LB = null; return lbRender(); }
    if (!el) { el = document.createElement('div'); el.id = 'lc-lb'; el.setAttribute('role', 'dialog'); document.body.appendChild(el); }
    document.body.classList.add('lc-lb-on');
    el.innerHTML = '<div class="lc-lb-top"><span>Foto de perfil</span><button class="lc-lb-x" onclick="app.lbFechar()" aria-label="Fechar">✕</button></div><div class="lc-lb-stage"><img src="' + esc(u) + '" alt=""></div><div class="lc-lb-info"><b>' + esc(w.nome || '') + '</b></div>';
  }
  document.addEventListener('keydown', function (e) {
    if (!LB || (e.target && /^(INPUT|TEXTAREA)$/.test(e.target.tagName))) return;
    if (e.key === 'Escape') app.lbFechar(); else if (e.key === 'ArrowLeft') app.lbIr(-1); else if (e.key === 'ArrowRight') app.lbIr(1);
  });
  // deslizar para o lado no celular
  var tx = null;
  document.addEventListener('touchstart', function (e) { if (LB && e.target.closest && e.target.closest('.lc-lb-stage')) tx = e.touches[0].clientX; }, { passive: true });
  document.addEventListener('touchend', function (e) { if (tx === null || !LB) return; var d = e.changedTouches[0].clientX - tx; tx = null; if (Math.abs(d) > 50) app.lbIr(d < 0 ? 1 : -1); }, { passive: true });
  // link de imagem vencido (aba aberta há mais de um dia): busca os dados de novo, no máximo 1 vez por minuto
  var ultimo = 0;
  document.addEventListener('error', function (e) {
    var t = e.target; if (!t || t.tagName !== 'IMG' || !/api\/img\.php/.test(t.src || '')) return;
    if (Date.now() - ultimo > 60000 && typeof softRefresh === 'function') { ultimo = Date.now(); softRefresh(); }
  }, true);

  /* ---------- ações ---------- */
  var actions = {
    /* foto de perfil */
    upPerfil: function (inp) {
      var f = inp.files && inp.files[0]; inp.value = ''; var w = eu(); if (!f || !w) return;
      var p = progresso('Enviando foto de perfil…');
      lcUpload(f, 'perfil', function (x) { p.set('Enviando foto de perfil… ' + Math.round(x * 100) + '%', x * 0.9); })
        .then(function (r) { p.set('Salvando…', 0.95); return DB.updateWorker(w.id, useApi ? { fotoKey: r.key } : { fotoUrl: r.url, foto: 1 }); })
        .then(refresh).then(function () { p.fim(); toast('✓', 'Foto de perfil atualizada.', 'ok'); })
        .catch(function (e) { p.fim(); erro(e); });
    },
    rmPerfil: function () {
      var w = eu(); if (!w || !confirm('Remover a foto de perfil?')) return;
      DB.updateWorker(w.id, useApi ? { fotoKey: '' } : { fotoUrl: '', foto: 0 }).then(refresh).then(function () { toast('✓', 'Foto removida.', 'ok'); }).catch(erro);
    },
    rotPerfil: function () {
      var w = eu(); if (!w || !w.fotoUrl) return; var p = progresso('Girando a foto…');
      girar(w.fotoKey, w.fotoUrl).then(function (r) { p.set('Salvando…', 0.8); return DB.updateWorker(w.id, useApi ? { fotoKey: r.key } : { fotoUrl: r.url, foto: 1 }); })
        .then(refresh).then(function () { p.fim(); }).catch(function (e) { p.fim(); erro(e); });
    },
    verPerfil: function (wid) { LB = { wid: wid || S.activeW, perfil: true }; lbRender(); },

    /* logo */
    upLogo: function (inp) {
      var f = inp.files && inp.files[0]; inp.value = ''; var co = curCo(); if (!f || !co) return;
      var p = progresso('Enviando logo…');
      lcUpload(f, 'logo', function (x) { p.set('Enviando logo… ' + Math.round(x * 100) + '%', x * 0.9); })
        .then(function (r) { p.set('Salvando…', 0.95); return DB.updateCompany(co.id, useApi ? { logoKey: r.key } : { logoUrl: r.url }); })
        .then(refresh).then(function () { p.fim(); toast('✓', 'Logo atualizado.', 'ok'); })
        .catch(function (e) { p.fim(); erro(e); });
    },
    rmLogo: function () {
      var co = curCo(); if (!co || !confirm('Remover o logo da empresa?')) return;
      DB.updateCompany(co.id, useApi ? { logoKey: '' } : { logoUrl: '' }).then(refresh).then(function () { toast('✓', 'Logo removido.', 'ok'); }).catch(erro);
    },
    rotLogo: function () {
      var co = curCo(); if (!co || !co.logoUrl) return; var p = progresso('Girando o logo…');
      girar(co.logoKey, co.logoUrl).then(function (r) { return DB.updateCompany(co.id, useApi ? { logoKey: r.key } : { logoUrl: r.url }); })
        .then(refresh).then(function () { p.fim(); }).catch(function (e) { p.fim(); erro(e); });
    },

    /* fotos do trabalho */
    upTrabalho: function (inp) { var fs = Array.prototype.slice.call(inp.files || []); inp.value = ''; actions.enviarFotos(fs); },
    soltarFotos: function (ev, el) {
      ev.preventDefault(); if (el) el.classList.remove('on');
      var fs = Array.prototype.slice.call((ev.dataTransfer && ev.dataTransfer.files) || []).filter(function (f) { return /^image\//.test(f.type); });
      if (!fs.length) { toast('⚠️', 'Arraste arquivos de imagem (JPG, PNG ou WEBP).', 'err'); return; }
      actions.enviarFotos(fs);
    },
    enviarFotos: function (fs) {
      var w = eu(); if (!fs.length || !w) return;
      var livre = MAX_ITENS - (w.fotos || []).length;
      if (livre <= 0) { toast('⚠️', 'Limite de ' + MAX_ITENS + ' fotos e projetos. Exclua alguma para adicionar.', 'err'); return; }
      if (fs.length > livre) toast('ℹ️', 'Só cabem mais ' + livre + ' foto(s). As demais foram ignoradas.');
      fs = fs.slice(0, livre);
      var leg = ((document.getElementById('pf-leg') || {}).value || '').trim().slice(0, 80), tot = fs.length, ok = [], falhas = [];
      var p = progresso('Enviando ' + tot + ' foto(s)…');
      fs.reduce(function (cadeia, f, i) {
        return cadeia.then(function () {
          return lcUpload(f, 'trabalho', function (x) { p.set('Enviando foto ' + (i + 1) + ' de ' + tot + '… ' + Math.round(x * 100) + '%', (i + x) / tot * 0.92); })
            .then(function (r) { ok.push(r); }, function (e) { falhas.push((f.name || 'foto') + ': ' + e.message); });
        });
      }, Promise.resolve()).then(function () {
        if (!ok.length) throw new Error(falhas[0] || 'Nenhuma foto enviada.');
        p.set('Salvando…', 0.96);
        var fotos = (w.fotos || []).slice(); ok.forEach(function (r) { fotos.push({ t: 'trabalho', k: r.key, u: r.url, l: leg }); });
        return salvarFotos(w, fotos);
      }).then(function () {
        p.fim(); var leg2 = document.getElementById('pf-leg'); if (leg2) leg2.value = '';
        toast('✓', ok.length + ' foto(s) adicionada(s).' + (falhas.length ? ' ' + falhas.length + ' com erro.' : ''), falhas.length ? 'err' : 'ok');
        if (falhas.length) toast('⚠️', esc(falhas.join(' · ')), 'err');
      }).catch(function (e) { p.fim(); erro(e); });
    },
    removeFoto: function (idx) {
      var w = eu(); if (!w || !w.fotos || !w.fotos[idx]) return;
      if (!confirm(w.fotos[idx].t === 'projeto' ? 'Excluir este projeto?' : 'Excluir esta foto?')) return;
      var fotos = w.fotos.slice(); fotos.splice(idx, 1);
      return salvarFotos(w, fotos).then(function () { toast('✓', 'Excluído.', 'ok'); }).catch(erro);
    },

    /* projetos */
    pjToggle: function (on, idx) { S.pjOpen = !!on; S.pjEdit = on && idx != null ? idx : null; render(); if (on) setTimeout(function () { var t = document.getElementById('pj-tit'); if (t) { t.scrollIntoView({ block: 'center' }); t.focus(); } }, 50); },
    salvarProjeto: function () {
      var w = eu(); if (!w) return; var g = function (id) { return document.getElementById(id); }, err = g('pj-err');
      var tit = (g('pj-tit').value || '').trim(), desc = (g('pj-desc').value || '').trim(), f = g('pj-file').files && g('pj-file').files[0];
      var ed = S.pjEdit != null ? (w.fotos || [])[S.pjEdit] : null;
      if (!tit) { err.textContent = 'Informe o título do projeto.'; return; }
      if (!f && !(ed && temImg(ed))) { err.textContent = 'Escolha uma foto do projeto.'; return; }
      if (!ed && (w.fotos || []).length >= MAX_ITENS) { err.textContent = 'Limite de ' + MAX_ITENS + ' fotos e projetos.'; return; }
      err.textContent = '';
      var p = f ? progresso('Enviando foto do projeto…') : null;
      (f ? lcUpload(f, 'projeto', function (x) { p.set('Enviando foto do projeto… ' + Math.round(x * 100) + '%', x * 0.9); }) : Promise.resolve(null)).then(function (r) {
        var fotos = (w.fotos || []).slice(), item = ed ? Object.assign({}, ed) : { t: 'projeto' };
        item.l = tit.slice(0, 80); item.d = desc.slice(0, 400);
        if (r) { item.k = r.key; item.u = r.url; delete item.c1; delete item.c2; }
        if (ed) fotos[S.pjEdit] = item; else fotos.push(item);
        return salvarFotos(w, fotos);
      }).then(function () { if (p) p.fim(); S.pjOpen = false; S.pjEdit = null; render(); toast('✓', ed ? 'Projeto atualizado.' : 'Projeto adicionado.', 'ok'); })
        .catch(function (e) { if (p) p.fim(); var el = document.getElementById('pj-err'); if (el) el.textContent = e.message || String(e); else erro(e); });
    },

    /* visualizador */
    lbAbrir: function (idx, dono, wid) { LB = { wid: wid || S.activeW, idx: idx, dono: !!dono && !wid, editLeg: false }; lbRender(); },
    lbFechar: function () { LB = null; lbRender(); },
    lbIr: function (d) {
      if (!LB || LB.perfil) return; var w = D.workers.find(function (x) { return x.id === LB.wid; }); if (!w) return;
      var l = lbLista(w, LB.dono), pos = l.indexOf(LB.idx); if (pos < 0) return;
      LB.idx = l[(pos + d + l.length) % l.length]; LB.editLeg = false; lbRender();
    },
    lbLeg: function (on) { if (LB) { LB.editLeg = !!on; lbRender(); } },
    lbSalvarLeg: function () {
      var w = eu(), inp = document.getElementById('lb-leg'); if (!w || !LB || !inp) return;
      var fotos = w.fotos.slice(); fotos[LB.idx] = Object.assign({}, fotos[LB.idx], { l: inp.value.trim().slice(0, 80) });
      salvarFotos(w, fotos).then(function () { LB.editLeg = false; lbRender(); }).catch(erro);
    },
    lbGirar: function () {
      var w = eu(); if (!w || !LB) return; var f = w.fotos[LB.idx]; if (!temImg(f)) return;
      var p = progresso('Girando…');
      girar(f.k, f.u).then(function (r) { p.set('Salvando…', 0.8); var fotos = w.fotos.slice(); fotos[LB.idx] = Object.assign({}, f, { k: r.key, u: r.url }); return salvarFotos(w, fotos); })
        .then(function () { p.fim(); lbRender(); }).catch(function (e) { p.fim(); erro(e); });
    },
    lbTrocar: function (inp) {
      var file = inp.files && inp.files[0]; inp.value = ''; var w = eu(); if (!file || !w || !LB) return;
      var idx = LB.idx, f = w.fotos[idx], p = progresso('Enviando a nova foto…');
      lcUpload(file, f.t === 'projeto' ? 'projeto' : 'trabalho', function (x) { p.set('Enviando a nova foto… ' + Math.round(x * 100) + '%', x * 0.9); })
        .then(function (r) { var fotos = w.fotos.slice(), n = Object.assign({}, f, { k: r.key, u: r.url }); delete n.c1; delete n.c2; fotos[idx] = n; return salvarFotos(w, fotos); })
        .then(function () { p.fim(); lbRender(); toast('✓', 'Foto trocada.', 'ok'); }).catch(function (e) { p.fim(); erro(e); });
    },
    lbMover: function (d) {
      var w = eu(); if (!w || !LB) return; var l = lbLista(w, true), pos = l.indexOf(LB.idx), alvo = l[pos + d]; if (alvo == null) return;
      var fotos = w.fotos.slice(), tmp = fotos[LB.idx]; fotos[LB.idx] = fotos[alvo]; fotos[alvo] = tmp;
      LB.idx = alvo; salvarFotos(w, fotos).then(lbRender).catch(erro);
    },
    lbExcluir: function () {
      var w = eu(); if (!w || !LB) return; var idx = LB.idx;
      if (!confirm(w.fotos[idx].t === 'projeto' ? 'Excluir este projeto?' : 'Excluir esta foto?')) return;
      var fotos = w.fotos.slice(); fotos.splice(idx, 1); LB.idx = -1;
      salvarFotos(w, fotos).then(function () { toast('✓', 'Excluída.', 'ok'); lbRender(); }).catch(erro);
    }
  };

  window.LcImg = { actions: actions, lbRender: lbRender };
  window.lcProgresso = progresso;
  window.lcSafeImg = lcSafeImg; window.lcFotoDe = lcFotoDe; window.lcBg = lcBg; window.lcTileStyle = lcTileStyle;
  window.lcPhotoBox = lcPhotoBox; window.lcFileBtn = lcFileBtn; window.lcUpload = lcUpload;
  window.lcPortfolioEditor = lcPortfolioEditor; window.lcGalleryHTML = lcGalleryHTML; window.lcThumbs = lcThumbs;
})();
