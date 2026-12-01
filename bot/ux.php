<?php
/*
 * Tribune Breizh · confort de lecture de la page d'accueil (demande de Ronan, 1er décembre 2026).
 * Ajouté à la fabrication de la page (bot/build.php), jamais dans src/index.html : les mises à jour
 * automatiques réécrivent la page sans pouvoir effacer ces réglages. Si la page change de forme,
 * chaque réglage s'efface en silence et la page reste entière.
 */

function tb_ux(): string {
  return <<<'HTML'
<style>
/* La liste des résultats de recherche doit pouvoir dépasser de l'en-tête (elle y était coupée) */
header.mast{overflow:visible}
/* En-tête resserré et lisibilité sur téléphone */
@media (max-width:600px){
  header.mast .wrap{padding-block:10px 18px;gap:8px 10px;align-items:center;flex-wrap:wrap}
  header.mast .brand{font-size:1.75rem;gap:9px}
  header.mast .dateline{flex:1 1 150px;font-size:.7rem;line-height:1.45;letter-spacing:.04em}
  header.mast .searchbar input{padding:9px 12px}
  .head{margin-bottom:14px}.head h2{font-size:1.9rem}
  main .wrap{padding-top:14px}
  .daylbl,.ai,.club-top,.breve .w,.kicker,th,.tag,.classes small,.stage-n small{font-size:.78rem}
  .note,.src,.legend,.hl3 small,.rank small,.ev .what small,.fact small,.buteur small{font-size:.86rem}
  .tab{padding:11px 14px}
  .dchip,.cplink,.morebtn,.favbtn,.pick{min-height:40px}
  .src a{display:inline-block;padding:4px 0}
  .hl3{grid-template-columns:minmax(0,1fr);gap:9px}.hl3 b{font-size:1.25rem}
}
/* Trois points clés avant le texte, résumés et longues listes repliés */
.lead>.hl3{margin:0 0 14px;border-top:0;border-bottom:1px solid var(--line);padding:0 0 12px}
.tbx-fold>p~p,.tbx-fold>.src{display:none}
.tbx-fold>p:first-of-type{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:4;overflow:hidden}
.tbx-off{display:none!important}
.tbx-nav{display:flex;gap:8px;overflow-x:auto;margin:-6px 0 18px;padding-bottom:4px}
.tbx-nav button{font:inherit;font-size:.84rem;font-weight:600;white-space:nowrap;border:1.5px solid var(--line);background:var(--surface);color:var(--ink);border-radius:999px;padding:8px 13px;cursor:pointer}
.tbx-clubs{margin-top:14px}
footer .histbtn{display:block;margin:14px 0 0;padding:9px 14px}
</style>
<script>
(function(){
  var view=document.getElementById('view'), tabs=document.getElementById('tabs');
  if(!view||!tabs) return;
  var opened={};
  /* L'agenda juste après « Mon club » */
  var ag=tabs.querySelector('[data-k="agenda"]'), mc=tabs.querySelector('[data-k="monclub"]');
  if(ag&&mc) tabs.insertBefore(ag,mc.nextSibling);
  /* Le réglage « Bretagne historique » en bas de page */
  var hb=document.getElementById('histbtn'), foot=document.querySelector('footer .wrap');
  if(hb&&foot) foot.appendChild(hb);

  function button(label,closed,key,toggle){
    var b=document.createElement('button'); b.type='button'; b.className='morebtn';
    function paint(){ var o=!!opened[key]; toggle(o); b.textContent=o?closed:label; b.setAttribute('aria-expanded',o?'true':'false'); }
    b.addEventListener('click',function(){ opened[key]=!opened[key]; paint(); });
    paint(); return b;
  }
  function tidy(){
    var root=view.querySelector('.view'); if(!root||root.getAttribute('data-tbx')) return;
    root.setAttribute('data-tbx','1');
    var tab=(tabs.querySelector('.tab[aria-selected="true"]')||{dataset:{}}).dataset.k||'';
    if(!tab||tab==='visuels') return;
    /* Résumés : trois points clés d'abord, le texte complet à la demande */
    root.querySelectorAll('section.lead,section.recit').forEach(function(s,i){
      var ps=s.querySelectorAll(':scope>p'); if(!s.querySelector(':scope>.ai')||!ps.length) return;
      var len=0; ps.forEach(function(p){len+=p.textContent.length}); if(len<320) return;
      var pts=s.querySelector(':scope>.hl3'), ai=s.querySelector(':scope>.ai');
      if(pts) s.insertBefore(pts,ai);
      s.appendChild(button('Lire la suite','Replier le résumé',tab+':r'+i,function(o){s.classList.toggle('tbx-fold',!o)}));
    });
    /* Classements : le haut du tableau et les clubs bretons */
    root.querySelectorAll('.tbl table').forEach(function(t,i){
      var rows=[].slice.call(t.querySelectorAll('tbody tr'));
      var extra=rows.filter(function(r,n){return n>=5&&!r.classList.contains('bzh')});
      if(rows.length<9||extra.length<3) return;
      var box=t.parentNode;
      box.parentNode.insertBefore(button('Classement complet ('+rows.length+' équipes)','Réduire le classement',tab+':t'+i,function(o){
        extra.forEach(function(r){r.classList.toggle('tbx-off',!o)})}),box.nextSibling);
    });
    /* Cartes des clubs : les premières seulement (jamais « Mes clubs ») */
    if(tab==='une') root.querySelectorAll('.clubs').forEach(function(g,i){
      if(g.getAttribute('style')) return;
      var cards=[].slice.call(g.children); if(cards.length<9) return;
      var b=button('Voir tous les clubs ('+cards.length+')','Réduire la liste',tab+':c'+i,function(o){
        cards.slice(6).forEach(function(c){c.classList.toggle('tbx-off',!o)})});
      b.classList.add('tbx-clubs'); g.parentNode.insertBefore(b,g.nextSibling);
    });
    /* Raccourcis en tête des longues rubriques */
    var heads=[].slice.call(root.querySelectorAll('.block>h3,.breves>h3,h3.sec-title')).filter(function(h){return h.offsetParent});
    var top=root.querySelector('.head');
    if(top&&heads.length>=4&&tab!=='monclub'){
      var nav=document.createElement('nav'); nav.className='tbx-nav'; nav.setAttribute('aria-label','Dans cette rubrique');
      heads.slice(0,12).forEach(function(h){
        var label=((h.firstChild&&h.firstChild.textContent)||h.textContent).trim(); if(!label) return;
        var b=document.createElement('button'); b.type='button'; b.textContent=label;
        b.addEventListener('click',function(){
          var bar=tabs.closest('nav'), y=h.getBoundingClientRect().top+window.scrollY-(bar?bar.offsetHeight:0)-16;
          window.scrollTo({top:y,behavior:'smooth'});
        });
        nav.appendChild(b);
      });
      top.parentNode.insertBefore(nav,top.nextSibling);
    }
  }
  function safe(){ try{tidy()}catch(e){ if(window.console) console.warn('tbx',e) } }
  new MutationObserver(safe).observe(view,{childList:true});
  safe();
})();
</script>
HTML;
}
