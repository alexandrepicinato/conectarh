/* Conecta RH — barra inferior no celular (v1.2). Só apresentação: espelha o menu existente (#crh-nav)
   e o sino do topo; cada toque aciona o botão original. Não grava dados. */
(function () {
  'use strict';
  var nav = document.getElementById('crh-nav');
  var topnav = document.getElementById('topnav');
  if (!nav || !topnav) return;
  var bar = document.createElement('nav');
  bar.id = 'lc-tabbar';
  bar.setAttribute('aria-label', 'Navegação');
  document.body.appendChild(bar);

  var curto = {
    'Vagas e candidatos': 'Vagas', 'Painel gerencial': 'Painel', 'Banco de currículos': 'Currículos',
    'Perfil da empresa': 'Perfil', 'Vagas disponíveis': 'Vagas', 'Meu perfil': 'Perfil'
  };

  function tab(label, svg, current, main, onClick, badge) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'lc-tab' + (main ? ' main' : '');
    b.innerHTML = (main ? '<span class="lc-fab">' + svg + '</span>' : svg) + '<span>' + label + '</span>' + (badge ? '<i class="lc-badge">' + badge + '</i>' : '');
    if (current) b.setAttribute('aria-current', 'page');
    b.addEventListener('click', onClick);
    return b;
  }

  var assinatura = '';
  function sync() {
    var links = Array.from(nav.querySelectorAll('button.crh-nav-link'));
    var papel = document.body.classList.contains('crh-company-nav') || document.body.classList.contains('crh-worker-nav');
    var dados = links.map(function (l) { return [l.textContent.trim(), l.getAttribute('aria-current') === 'page']; });
    var nova = JSON.stringify([dados, !!topnav.querySelector('.lc-avatar'), papel]);
    if (nova === assinatura) return;
    assinatura = nova;

    bar.replaceChildren();
    document.body.classList.toggle('lc-has-tabbar', links.length > 0);
    if (!links.length) return;
    var itens = links.map(function (l, i) {
      var nome = l.textContent.trim();
      var svg = l.querySelector('svg') ? l.querySelector('svg').outerHTML : '';
      return { nome: curto[nome] || nome, svg: svg, atual: l.getAttribute('aria-current') === 'page', i: i };
    });
    function abrir(i) { return function () { var alvo = nav.querySelectorAll('button.crh-nav-link')[i]; if (alvo) alvo.click(); window.scrollTo({ top: 0 }); }; }

    if (!papel) {
      /* Administração: muitas abas, rolagem horizontal, sem botão central. */
      bar.className = 'scroll';
      itens.forEach(function (it) { bar.appendChild(tab(it.nome, it.svg, it.atual, false, abrir(it.i))); });
      return;
    }
    bar.className = '';
    var principal = itens[0];
    /* Sino e perfil ficam na barra superior; o perfil sai daqui quando há a foto/iniciais no topo. */
    var temAvatar = !!topnav.querySelector('.lc-avatar');
    var lista = itens.slice(1).filter(function (it) { return !(temAvatar && it.nome === 'Perfil'); })
      .map(function (it) { return tab(it.nome, it.svg, it.atual, false, abrir(it.i)); });
    lista.splice(Math.floor(lista.length / 2), 0, tab(principal.nome, principal.svg, principal.atual, true, abrir(principal.i)));
    lista.forEach(function (b) { bar.appendChild(b); });
  }

  var obs = new MutationObserver(function () { window.requestAnimationFrame(sync); });
  obs.observe(nav, { childList: true, subtree: true, attributes: true, attributeFilter: ['aria-current'] });
  obs.observe(topnav, { childList: true, subtree: true });
  obs.observe(document.body, { attributes: true, attributeFilter: ['class'] });
  sync();
})();
