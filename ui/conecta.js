/* Presentation adapter only: mirrors existing navigation and never writes application data. */
(function () {
  'use strict';
  var view = document.getElementById('view');
  var topnav = document.getElementById('topnav');
  var nav = document.getElementById('crh-nav');
  if (!view || !topnav || !nav) return;
  var icons = [
    '<rect x="4" y="6" width="16" height="14" rx="2"/><path d="M8 6V4h8v2M4 11h16M10 11v3h4v-3"/>',
    '<path d="M4 19V5M4 19h16M8 15v-3M12 15V8M16 15V5"/>',
    '<circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6M18 14a5 5 0 0 1 3 4v2"/>',
    '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 7h2M14 7h1M9 11h2M14 11h1M10 21v-6h4v6"/>'
  ];
  var palette = {
    'rgb(15, 34, 54)': '#211739', 'rgb(58, 79, 99)': '#736985',
    'rgb(238, 79, 50)': '#7434E8', 'rgb(251, 227, 220)': '#F0E9FF',
    'rgb(248, 245, 239)': '#F8F7FC', 'rgb(228, 221, 208)': '#EAE5F3',
    'rgb(239, 233, 221)': '#F2ECFA', 'rgb(250, 248, 244)': '#FAF8FD',
    'rgb(244, 241, 234)': '#F6F2FC', 'rgb(14, 140, 114)': '#178968',
    'rgb(216, 238, 231)': '#E6F6EF'
  };
  function label(text) { return text.replace(/^[^\p{L}\p{N}]+/u, '').trim(); }
  function recolor(root) {
    root.querySelectorAll('[style]').forEach(function (el) {
      ['color', 'backgroundColor', 'borderColor'].forEach(function (property) {
        var old = el.style[property];
        if (palette[old]) el.style[property] = old === 'rgb(15, 34, 54)' && property === 'backgroundColor' ? '#6331AC' : palette[old];
      });
    });
    root.querySelectorAll('svg [stroke]').forEach(function (el) {
      var old = el.getAttribute('stroke');
      var replacement = {'#E4DDD0':'#EAE5F3', '#EE4F32':'#7434E8', '#0F2236':'#7434E8'}[old];
      if (replacement) el.setAttribute('stroke', replacement);
    });
  }
  function brand(root) {
    var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT), node;
    var nodes = [];
    while ((node = walker.nextNode())) if (/\bEncaixa\b/.test(node.nodeValue) && !node.parentElement.closest('.mono,script,style,textarea,option')) nodes.push(node);
    nodes.forEach(function (n) { n.nodeValue = n.nodeValue.replace(/\bEncaixa\b/g, 'Conecta RH'); });
  }
  var signature = '';
  function sync() {
    observer.disconnect();
    try {
      var company = view.querySelector('.comptabs');
      var worker = view.querySelector('.wtabs');
      var auth = view.querySelector('.authwrap');
      var group = company || worker || (!auth && view.querySelector('.admtabs'));
      var buttons = group ? Array.from(group.querySelectorAll(':scope > button')) : [];
      var labels = company ? ['Vagas e candidatos', 'Painel gerencial', 'Banco de currículos', 'Perfil da empresa'] : worker ? ['Vagas disponíveis', 'Meu perfil'] : buttons.map(function (b) { return label(b.textContent); });
      document.body.classList.toggle('crh-company-nav', !!company);
      document.body.classList.toggle('crh-worker-nav', !!worker);
      document.body.classList.toggle('crh-auth', !!auth);
      var active = buttons.findIndex(function (b) { return b.classList.contains('on'); });
      var newSignature = JSON.stringify([labels, active, !!auth]);
      if (signature !== newSignature) {
        var focused = nav.contains(document.activeElement) ? Array.from(nav.children).indexOf(document.activeElement) : -1;
        nav.replaceChildren();
        if (buttons.length) buttons.forEach(function (_, i) {
          var link = document.createElement('button');
          link.type = 'button'; link.className = 'crh-nav-link';
          link.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + icons[(company ? i : worker ? (i === 0 ? 0 : 2) : i) % icons.length] + '</svg>';
          var text = document.createElement('span'); text.textContent = labels[i]; link.appendChild(text);
          if (i === active) link.setAttribute('aria-current', 'page');
          link.addEventListener('click', function () {
            /* Resolve the current original button after every application redraw. */
            var source = view.querySelector(company ? '.comptabs' : worker ? '.wtabs' : '.admtabs');
            var target = source && source.querySelectorAll(':scope > button')[i];
            if (target) target.click();
          });
          nav.appendChild(link);
        });
        else {
          var entry = document.createElement('span'); entry.className = 'crh-nav-link'; entry.setAttribute('aria-current', 'page');
          entry.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10 12 3l9 7M5 9v12h14V9M9 21v-8h6v8"/></svg><span>Boas-vindas</span>';
          nav.appendChild(entry);
        }
        if (focused >= 0 && nav.children[focused]) nav.children[focused].focus({preventScroll:true});
        signature = newSignature;
      }
      var title = 'Bem-vindo ao Conecta RH';
      var subtitle = 'Uma conexão pode transformar o próximo passo da sua história.';
      var eyebrow = 'PESSOAS & OPORTUNIDADES';
      if (company) {
        title = ['Conecte sua próxima contratação.', 'Seu recrutamento, em perspectiva.', 'Encontre o talento certo.', 'Sua empresa. Sua história.'][active] || title;
        subtitle = ['Gerencie vagas e conheça os profissionais que combinam com sua equipe.', 'Acompanhe os indicadores e a evolução das suas contratações.', 'Explore perfis, experiências e habilidades para a sua próxima oportunidade.', 'Mantenha seu perfil, responsáveis e obras sempre atualizados.'][active] || subtitle;
        eyebrow = 'ESPAÇO DA EMPRESA';
      } else if (worker) {
        title = active === 1 ? 'Seu talento merece destaque.' : 'Seu próximo passo começa aqui.';
        subtitle = active === 1 ? 'Apresente suas experiências, habilidades e conquistas em um só lugar.' : 'Descubra vagas e encontre oportunidades que combinam com você.';
        eyebrow = 'ESPAÇO DO PROFISSIONAL';
      } else if (buttons.length) {
        title = 'Gestão da plataforma'; subtitle = 'Configure serviços e acompanhe a operação do Conecta RH.'; eyebrow = 'ADMINISTRAÇÃO';
      }
      document.getElementById('crh-title').textContent = title;
      document.getElementById('crh-subtitle').textContent = subtitle;
      document.getElementById('crh-eyebrow').textContent = eyebrow;
      recolor(view); brand(view); brand(topnav);
    } finally {
      observer.observe(view, {childList:true, subtree:true});
      observer.observe(topnav, {childList:true, subtree:true});
    }
  }
  var observer = new MutationObserver(sync);
  sync();
})();
