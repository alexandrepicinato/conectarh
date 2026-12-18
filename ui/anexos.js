/* Encaixa — itens do perfil que valem pontos, sem marcação manual.
   Cada item só fica ✓ quando existe de verdade:
     CPF verificado ......... documento (RG/CNH) enviado e aprovado pela equipe
     Telefone confirmado .... código de 6 dígitos recebido no WhatsApp
     Foto de perfil ......... imagem enviada
     Currículo em PDF ....... arquivo PDF anexado
     Vídeo de apresentação .. vídeo enviado
     Experiências / Habilidades / Apresentação ... preenchidas no currículo
   Anexos grandes vão em partes de 1 MB (funciona com o limite de upload da hospedagem).
   Carregado antes do script principal; as funções usam S, D, DB, useApi… só quando chamadas. */
(function () {
  'use strict';
  var LIM = { cv: 10, video: 80, doc: 10 };   // MB
  var VIDEO_MAX_S = 120;

  function trustHas(w, k) {
    if (!w) return false;
    if (k === 'expOk') return useApi ? !!w.expOk : (w.experiencias || []).length > 0;
    if (k === 'skills') return useApi ? !!w.skills : ((w.areas || []).length + (w.conhecimentos || []).length) > 0;
    if (k === 'bio') return useApi ? !!w.bio : String(w.resumo || '').trim().length >= 30;
    if (k === 'foto') return useApi ? !!w.foto : !!w.fotoUrl;
    if (k === 'cv') return useApi ? !!w.cv : !!w.cvUrl;
    if (k === 'video') return useApi ? !!w.video : !!w.videoUrl;
    return !!w[k];
  }
  function eu() { return D.workers.find(function (x) { return x.id === S.activeW; }); }
  function arq(tipo, txt, cls) {
    var acc = tipo === 'cv' ? 'application/pdf,.pdf' : tipo === 'video' ? 'video/mp4,video/webm,video/quicktime,.mp4,.mov,.webm' : 'application/pdf,image/jpeg,image/png,.pdf,.jpg,.jpeg,.png';
    return '<label class="' + (cls || 'add') + ' lc-file">' + txt + '<input type="file" accept="' + acc + '" onchange="app.anexar(\'' + tipo + '\',this)"></label>';
  }
  function linkSeguro(u) { return lcSafeImg(u); }

  /* ---------- linha do checklist ---------- */
  function lcChecklistRow(w, it) {
    var on = trustHas(w, it.k), acao = '', extra = '';
    switch (it.k) {
      case 'cpf':
        if (on) acao = '<span class="selo verif">verificado</span>';
        else if (w.docStatus === 'pendente') acao = '<span class="selo self">em análise</span>';
        else {
          acao = arq('doc', w.docStatus === 'recusado' ? 'enviar de novo' : 'enviar documento');
          extra = w.docStatus === 'recusado' ? '<div class="lc-chk-msg err">Documento recusado: ' + esc(w.docMotivo || 'ilegível') + '</div>' : '<div class="lc-chk-msg">Foto ou PDF do RG ou da CNH, com o número do CPF legível. A equipe confere e apaga o arquivo depois.</div>';
        }
        break;
      case 'telVerif':
        if (on) acao = '<span class="selo verif">confirmado</span>';
        else if (S.telEnviado) {
          acao = '<button class="add" onclick="app.telCodigo()">reenviar</button>';
          extra = '<div class="lc-tel"><input id="tel-cod" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="Código de 6 dígitos" onkeydown="if(event.key===\'Enter\')app.telConfirmar()"><button class="smallbtn pri" onclick="app.telConfirmar()">Confirmar</button></div>' +
            '<div class="lc-chk-msg">Enviamos um código pelo WhatsApp para o número terminado em ' + esc(S.telEnviado) + '.</div>';
        } else {
          acao = '<button class="add" onclick="app.telCodigo()">confirmar</button>';
          extra = '<div class="lc-chk-msg">Você recebe um código no WhatsApp ' + (w.tel ? '(' + esc(w.tel) + ')' : '— cadastre o telefone em "Editar meus dados"') + '.</div>';
        }
        break;
      case 'foto':
        acao = on && w.fotoUrl ? '<button class="rm" onclick="app.verPerfil()">ver</button>' : '<label class="add lc-file">enviar foto<input type="file" accept="image/*" onchange="app.upPerfil(this)"></label>';
        break;
      case 'cv':
        acao = on ? (linkSeguro(w.cvUrl) ? '<a class="rm" href="' + esc(linkSeguro(w.cvUrl)) + '" target="_blank" rel="noopener">ver PDF</a>' : '') + arq('cv', 'trocar', 'rm') + '<button class="rm" onclick="app.anexoRemover(\'cv\')">remover</button>'
          : arq('cv', 'anexar PDF');
        break;
      case 'video':
        acao = on ? (linkSeguro(w.videoUrl) ? '<button class="rm" onclick="app.verVideo()">ver</button>' : '') + arq('video', 'trocar', 'rm') + '<button class="rm" onclick="app.anexoRemover(\'video\')">remover</button>'
          : arq('video', 'enviar vídeo');
        if (!on) extra = '<div class="lc-chk-msg">Até ' + (VIDEO_MAX_S / 60) + ' minutos (MP4, MOV ou WEBM, até ' + LIM.video + ' MB): fale seu nome, sua função e onde já trabalhou.</div>';
        break;
      default:   // expOk, skills, bio: saem do currículo
        acao = on ? '<span class="selo verif">automático</span>' : '<button class="add" onclick="app.irCurriculo()">preencher</button>';
    }
    return '<div class="chk lc-chk"><div class="dot ' + (on ? 'done' : 'todo') + '">' + (on ? '✓' : '+') + '</div><div class="info"><div class="t">' + it.t + '</div><div class="src">' + it.src + '</div>' + extra + '</div><div class="pts">+' + it.pts + '</div><div class="lc-chk-act">' + acao + '</div></div>';
  }

  /* ---------- anexos no perfil visto pela empresa ---------- */
  function lcAnexosHTML(w) {
    var cv = linkSeguro(w.cvUrl), vd = linkSeguro(w.videoUrl), h = '';
    if (!cv && !vd) return '';
    h += '<div class="kpisec" style="margin:14px 0 6px">Anexos</div><div class="lc-anexos">';
    if (cv) h += '<a class="smallbtn" href="' + esc(cv) + '" target="_blank" rel="noopener">📄 Currículo em PDF</a>';
    if (vd) h += '<button class="smallbtn" onclick="app.verVideo(\'' + esc(w.id) + '\')">▶ Vídeo de apresentação</button>';
    return h + '</div>';
  }

  /* ---------- envio em partes ---------- */
  function apiForm(rota, campos) {
    return new Promise(function (res, rej) {
      var fd = new FormData(); Object.keys(campos).forEach(function (k) { fd.append(k, campos[k]); });
      var x = new XMLHttpRequest(); x.open('POST', API_BASE + '?r=' + rota);
      var h = apiHeaders(); Object.keys(h).forEach(function (n) { x.setRequestHeader(n, h[n]); });
      x.onload = function () { var j; try { j = JSON.parse(x.responseText); } catch (e) { j = { error: x.status === 413 ? 'Parte grande demais para o servidor.' : 'Resposta inválida do servidor.' }; } (x.status >= 200 && x.status < 300 && !j.error) ? res(j) : rej(new Error(friendlyErr(j.error || ('Erro ' + x.status)))); };
      x.onerror = function () { rej(new Error('Sem conexão.')); };
      x.send(fd);
    });
  }
  function enviarEmPartes(tipo, file, onProg) {
    return api('anexo/inicio', { tipo: tipo, size: file.size, nome: file.name }).then(function (ini) {
      var parte = ini.parte || 1048576, off = 0, falhas = 0;
      function prox() {
        if (off >= file.size) return api('anexo/fim', { id: ini.id });
        return apiForm('anexo/parte', { id: ini.id, offset: String(off), parte: file.slice(off, off + parte) })
          .then(function (r) { off = r.recebido; falhas = 0; onProg(off / file.size); return prox(); },
                function (e) { if (++falhas > 3) throw e; return new Promise(function (ok) { setTimeout(ok, 1500 * falhas); }).then(prox); });
      }
      return prox();
    });
  }
  function duracaoVideo(file) {
    return new Promise(function (res) {
      var v = document.createElement('video'), u = URL.createObjectURL(file), feito = false;
      var fim = function (d) { if (feito) return; feito = true; URL.revokeObjectURL(u); res(d); };
      v.preload = 'metadata'; v.onloadedmetadata = function () { fim(v.duration); }; v.onerror = function () { fim(null); };
      setTimeout(function () { fim(null); }, 4000); v.src = u;
    });
  }
  function validar(tipo, file) {
    var nome = (file.name || '').toLowerCase();
    if (file.size > LIM[tipo] * 1048576) return 'Arquivo grande demais (máximo ' + LIM[tipo] + ' MB).';
    if (tipo === 'cv' && !(/pdf$/.test(file.type) || /\.pdf$/.test(nome))) return 'O currículo precisa ser um arquivo PDF.';
    if (tipo === 'video' && !(/^video\//.test(file.type) || /\.(mp4|mov|webm)$/.test(nome))) return 'Escolha um arquivo de vídeo (MP4, MOV ou WEBM).';
    if (tipo === 'doc' && !(/pdf$|jpe?g$|png$/.test(file.type) || /\.(pdf|jpe?g|png)$/.test(nome))) return 'Envie o documento em PDF, JPG ou PNG.';
    return '';
  }

  /* ---------- player de vídeo ---------- */
  function abrirVideo(w) {
    var u = linkSeguro(w && w.videoUrl); if (!u) return;
    var el = document.createElement('div'); el.id = 'lc-lb'; el.setAttribute('role', 'dialog');
    el.innerHTML = '<div class="lc-lb-top"><span>Vídeo de apresentação' + (w.nome ? ' · ' + esc(w.nome) : '') + '</span><button class="lc-lb-x" aria-label="Fechar">✕</button></div>' +
      '<div class="lc-lb-stage"><video controls playsinline preload="metadata" src="' + esc(u) + '"></video></div>';
    var fechar = function () { el.remove(); document.body.classList.remove('lc-lb-on'); document.removeEventListener('keydown', esc_); };
    var esc_ = function (e) { if (e.key === 'Escape') fechar(); };
    el.querySelector('.lc-lb-x').onclick = fechar; document.addEventListener('keydown', esc_);
    document.body.appendChild(el); document.body.classList.add('lc-lb-on');
  }

  /* ---------- administração: verificação de CPF ---------- */
  function lcAdminVerif() {
    if (!useApi) return '<div class="block"><p class="pp">A verificação de documentos funciona com o servidor ligado (fora do modo demonstração).</p></div>';
    if (!S.verif) { if (!S.verifLoading) { S.verifLoading = true; api('admin/verificacoes').then(function (j) { S.verif = j.itens || []; S.verifLoading = false; render(); }).catch(function (e) { S.verifLoading = false; S.verif = []; showErr(e); }); } return '<div class="block"><p class="pp">Carregando…</p></div>'; }
    var h = '<div class="block"><h4>🪪 Documentos para verificar o CPF</h4><p class="pp">Confira se o nome, o CPF e a data de nascimento do documento batem com o cadastro. Ao aprovar ou recusar, o arquivo é apagado do servidor.</p>';
    if (!S.verif.length) return h + '<p style="font-size:13px;color:var(--lc-muted)">Nenhum documento aguardando análise.</p><button class="smallbtn" onclick="app.verifAtualizar()">Atualizar</button></div>';
    h += S.verif.map(function (v) {
      var u = linkSeguro(v.docUrl);
      return '<div class="lc-verif"><div class="lc-verif-doc">' + (u ? (v.docTipo === 'pdf' ? '<a class="smallbtn" href="' + esc(u) + '" target="_blank" rel="noopener">📄 Abrir PDF</a>' : '<a href="' + esc(u) + '" target="_blank" rel="noopener"><img src="' + esc(u) + '" alt="Documento"></a>') : '') + '</div>' +
        '<div class="lc-verif-dados"><b>' + esc(v.nome || '') + '</b><span>CPF ' + esc(v.documento || '—') + '</span><span>Nascimento ' + esc(v.nascimento ? v.nascimento.split('-').reverse().join('/') : '—') + '</span><span>' + esc(v.cidade || '') + '</span>' +
        '<div class="lc-verif-act"><button class="smallbtn pri" onclick="app.verifDecidir(\'' + esc(v.workerId) + '\',true)">✓ Aprovar</button><input id="mot-' + esc(v.workerId) + '" placeholder="Motivo da recusa (o profissional verá)" maxlength="200"><button class="smallbtn" onclick="app.verifDecidir(\'' + esc(v.workerId) + '\',false)">Recusar</button></div></div></div>';
    }).join('');
    return h + '</div>';
  }

  /* ---------- ações ---------- */
  var actions = {
    anexar: function (tipo, inp) {
      var file = inp.files && inp.files[0]; inp.value = ''; var w = eu(); if (!file || !w) return;
      var e0 = validar(tipo, file); if (e0) { toast('⚠️', esc(e0), 'err'); return; }
      var nome = { cv: 'currículo', video: 'vídeo', doc: 'documento' }[tipo];
      var antes = tipo === 'video' ? duracaoVideo(file).then(function (d) { if (d && d > VIDEO_MAX_S + 5) throw new Error('O vídeo tem ' + Math.round(d) + ' s. O máximo é ' + VIDEO_MAX_S + ' s (' + (VIDEO_MAX_S / 60) + ' min).'); }) : Promise.resolve();
      var p;
      antes.then(function () {
        p = lcProgresso('Enviando ' + nome + '…');
        if (!useApi) {   // demonstração: fica só nesta aba
          var u = URL.createObjectURL(file), patch = {};
          if (tipo === 'cv') { patch.cvUrl = u; patch.cv = 1; } else if (tipo === 'video') { patch.videoUrl = u; patch.video = 1; } else { patch.docStatus = 'pendente'; }
          p.set('Enviando ' + nome + '… 100%', 1); return DB.updateWorker(w.id, patch);
        }
        return enviarEmPartes(tipo, file, function (x) { p.set('Enviando ' + nome + '… ' + Math.round(x * 100) + '%', x * 0.97); });
      }).then(refresh).then(function () {
        p.fim(); toast('✓', tipo === 'doc' ? 'Documento enviado. A equipe vai conferir e avisar.' : (tipo === 'cv' ? 'Currículo anexado.' : 'Vídeo enviado.'), 'ok');
      }).catch(function (e) { if (p) p.fim(); toast('⚠️', esc(e.message || String(e)), 'err'); });
    },
    anexoRemover: function (tipo) {
      var w = eu(); if (!w || !confirm(tipo === 'cv' ? 'Remover o currículo em PDF?' : 'Remover o vídeo de apresentação?')) return;
      (useApi ? api('anexo/remover', { tipo: tipo }) : DB.updateWorker(w.id, tipo === 'cv' ? { cvUrl: '', cv: 0 } : { videoUrl: '', video: 0 }))
        .then(refresh).then(function () { toast('✓', 'Removido.', 'ok'); }).catch(showErr);
    },
    verVideo: function (wid) { abrirVideo(D.workers.find(function (x) { return x.id === (wid || S.activeW); })); },
    irCurriculo: function () {
      if (app.cvEdit) app.cvEdit(true);
      setTimeout(function () { var t = document.getElementById('cv-resumo'); if (t) { t.scrollIntoView({ block: 'center', behavior: 'smooth' }); t.focus(); } }, 60);
    },
    telCodigo: function () {
      var w = eu(); if (!w) return;
      if (!useApi) { S.telEnviado = String(w.tel || '').replace(/\D/g, '').slice(-4) || '0000'; S.telDemo = '123456'; render(); toast('ℹ️', 'Modo demonstração: use o código 123456.'); return; }
      api('tel/codigo', {}).then(function (j) { if (j.jaConfirmado) return refresh(); S.telEnviado = j.final || '••••'; render(); toast('✓', 'Código enviado pelo WhatsApp.', 'ok'); setTimeout(function () { var i = document.getElementById('tel-cod'); if (i) i.focus(); }, 60); }).catch(showErr);
    },
    telConfirmar: function () {
      var w = eu(), c = ((document.getElementById('tel-cod') || {}).value || '').replace(/\D/g, ''); if (!w) return;
      if (c.length !== 6) { toast('⚠️', 'Digite os 6 números do código.', 'err'); return; }
      var pr = useApi ? api('tel/confirmar', { codigo: c }) : (c === S.telDemo ? DB.updateWorker(w.id, { telVerif: 1 }) : Promise.reject(new Error('Código incorreto.')));
      pr.then(function () { S.telEnviado = null; return refresh(); }).then(function () { toast('✓', 'Telefone confirmado.', 'ok'); }).catch(showErr);
    },
    verifAtualizar: function () { S.verif = null; render(); },
    verifDecidir: function (wid, aprovar) {
      var m = ((document.getElementById('mot-' + wid) || {}).value || '').trim();
      if (!aprovar && !m) { toast('⚠️', 'Escreva o motivo da recusa.', 'err'); return; }
      api('admin/verificacao', { workerId: wid, aprovar: !!aprovar, motivo: m }).then(function () { S.verif = (S.verif || []).filter(function (v) { return v.workerId !== wid; }); toast('✓', aprovar ? 'CPF verificado.' : 'Documento recusado.', 'ok'); return refresh(); }).catch(showErr);
    },
    toggleItem: function () { toast('ℹ️', 'Os itens do perfil são marcados sozinhos quando você envia ou preenche o que falta.'); }
  };

  window.LcAnexos = { actions: actions };
  window.trustHas = trustHas; window.lcChecklistRow = lcChecklistRow; window.lcAnexosHTML = lcAnexosHTML; window.lcAdminVerif = lcAdminVerif;
})();
