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
#tabs [data-k="agenda"]{display:none}
.searchbar.tbx-hasag{display:flex;gap:8px}
.searchbar.tbx-hasag input{flex:1;min-width:0}
.tbx-agenda{flex:none;display:flex;align-items:center;gap:7px;font:inherit;font-size:.88rem;font-weight:700;background:transparent;color:var(--ink);border:1.5px solid var(--line);border-radius:10px;padding:0 13px;min-height:42px;cursor:pointer}
.tbx-agenda:hover,.tbx-agenda[aria-current="page"]{border-color:var(--ink)}
.tbx-agenda svg{width:20px;height:20px;color:var(--accent)}
/* Filtres (agenda, foot amateur) */
.tbx-nav button[aria-pressed="true"]{border-color:var(--ink);background:var(--ink);color:var(--surface)}
.tbx-empty{margin:12px 0}
@media (max-width:600px){
  .depts{flex-wrap:nowrap;overflow-x:auto;margin-bottom:8px;padding:2px}.depts .dchip{white-space:nowrap}
  .ev{padding:9px 0;grid-template-columns:3.2em minmax(0,1fr)}
  .ev .dd b{font-size:1.6rem}
  .ev .tv.tbc{display:none}
  .ev .hr{align-items:center;margin-top:2px}
  .ev .hr .tag{margin-left:auto;font-size:.68rem;padding:1px 5px}
}
/* Invitation à choisir son club */
.tbx-invite{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;margin-bottom:16px!important;padding:12px 14px}
.tbx-invite span{flex:1 1 200px}
.tbx-invite .favbtn.x{border:0;color:var(--muted);padding:7px 6px}
</style>
<script>
(function(){
  var view=document.getElementById('view'), tabs=document.getElementById('tabs');
  if(!view||!tabs) return;
  var opened={};
  /* L'agenda quitte le menu (demande de Ronan) : on y accède par un bouton à côté de la recherche */
  var ag=tabs.querySelector('[data-k="agenda"]'), q=document.getElementById('q'), bar=q&&q.closest('.searchbar');
  if(ag&&bar){
    var cal=document.createElement('button'); cal.type='button'; cal.className='tbx-agenda';
    cal.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M7.5 14h.01M12 14h.01M16.5 14h.01M7.5 17.5h.01M12 17.5h.01"/></svg><span>Agenda</span>';
    cal.addEventListener('click',function(){ var r=document.getElementById('qres'); if(r) r.hidden=true; ag.click(); window.scrollTo(0,0); });
    bar.classList.add('tbx-hasag'); bar.insertBefore(cal,q.nextSibling);
    if(window.matchMedia('(max-width:600px)').matches) q.placeholder='Rechercher un club';
    var mark=function(){ if(ag.getAttribute('aria-selected')==='true') cal.setAttribute('aria-current','page'); else cal.removeAttribute('aria-current'); };
    new MutationObserver(mark).observe(tabs,{subtree:true,childList:true,attributes:true,attributeFilter:['aria-selected']}); mark();
  } else if(ag) ag.style.display='block';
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
    if(!tab) return club(root);
    if(tab==='visuels') return;
    if(tab==='une') invite(root);
    if(tab==='voile') sail(root);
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
    if(tab==='agenda') return agenda(root);
    if(tab==='amateur') return amateur(root);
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
  /* Fiche d'un club dans la page : matchs d'abord, long texte à la demande */
  function club(root){
    var lead=root.querySelector('section.lead'), fav=lead&&lead.querySelector('[data-fav]'); if(!fav) return;
    var grid=root.querySelector('.grid2'), blocks=grid?grid.children:[];
    if(blocks.length>1) grid.insertBefore(blocks[1],blocks[0]);
    var note=lead.querySelector(':scope>p.note');
    if(note&&note.textContent.length>260){
      var b=button('Lire le fil de la saison','Replier le texte','club:'+fav.getAttribute('data-fav'),function(o){note.classList.toggle('tbx-off',!o)});
      lead.insertBefore(b,note);
    }
    if(grid) lead.querySelectorAll(':scope>.hl3').forEach(function(m){ grid.parentNode.insertBefore(infos(m),grid.nextSibling) });
  }
  function infos(m){
    var s=document.createElement('section'); s.className='block'; s.style.marginTop='24px';
    var h=document.createElement('h3'); h.textContent='Fiche du club'; s.appendChild(h); m.style.borderTop='0'; s.appendChild(m); return s;
  }
  /* Invitation à suivre un club, en haut de « À la une » tant qu'aucun n'est choisi */
  function invite(root){
    var h=root.querySelector('.block.hint'); if(!h) return;
    var off=false; try{off=localStorage.getItem('tb-hint-off')==='1'}catch(e){}
    if(off) return;
    h.className='block hint tbx-invite'; h.textContent='';
    var t=document.createElement('span'); t.textContent='Suivez votre club : ses résultats et ses matchs s\u2019afficheront ici.';
    var go=document.createElement('button'); go.type='button'; go.className='favbtn'; go.textContent='Choisir mon club'; go.setAttribute('data-go','monclub');
    var x=document.createElement('button'); x.type='button'; x.className='favbtn x'; x.textContent='Plus tard';
    x.addEventListener('click',function(){ try{localStorage.setItem('tb-hint-off','1')}catch(e){} h.remove(); });
    h.appendChild(t); h.appendChild(go); h.appendChild(x);
    var head=root.querySelector('.head'); if(head) head.parentNode.insertBefore(h,head.nextSibling);
  }
  /* Route du Rhum terminée : résumé et classement d'abord, le reste à la demande */
  function sail(root){
    if(typeof RHUM==='undefined'||!RHUM.fin) return;
    var today=new Date().toLocaleDateString('sv-SE',{timeZone:'Europe/Paris'}); if(today<=RHUM.fin) return;
    var by={}; root.querySelectorAll('section.block').forEach(function(s){var h=s.querySelector(':scope>h3'); if(h) by[h.textContent]=s});
    if(by['Le départ']) by['Le départ'].classList.add('tbx-off');
    var cl=by['Le classement des Bretons'], recit=root.querySelector('section.recit');
    if(cl&&recit){ cl.classList.add('wide'); recit.parentNode.insertBefore(cl,recit.nextSibling); }
    if(cl){
      var rows=[].slice.call(cl.querySelectorAll(':scope>.rh-row'));
      if(rows.length>10) cl.insertBefore(button('Tout le classement ('+rows.length+' Bretons)','Réduire le classement','voile:cl',function(o){
        rows.slice(8).forEach(function(r){r.classList.toggle('tbx-off',!o)})}),rows[rows.length-1].nextSibling);
    }
    [['Les flottes','Voir les flottes au départ'],['Skippers bretons','Voir les skippers bretons']].forEach(function(p){
      var s=by[p[0]]; if(!s) return;
      var parts=[].slice.call(s.children).filter(function(e){return e.tagName!=='H3'});
      s.appendChild(button(p[1],'Replier','voile:'+p[0],function(o){parts.forEach(function(e){e.classList.toggle('tbx-off',!o)})}));
    });
  }
  function chips(root,label,list,key,apply){
    var nav=document.createElement('nav'); nav.className='tbx-nav'; nav.setAttribute('aria-label',label);
    if(!list.some(function(c){return c[0]===opened[key]})) opened[key]=list[0][0];
    function paint(){ [].forEach.call(nav.children,function(b){b.setAttribute('aria-pressed',b.dataset.v===opened[key])}); apply(opened[key]); }
    list.forEach(function(c){
      var b=document.createElement('button'); b.type='button'; b.dataset.v=c[0]; b.textContent=c[1];
      b.addEventListener('click',function(){ opened[key]=c[0]; paint(); }); nav.appendChild(b);
    });
    return {nav:nav,paint:paint};
  }
  /* Agenda : lignes compactes, filtres « Ce week-end » et par sport */
  function agenda(root){
    var evs=[].slice.call(root.querySelectorAll('.ev')); if(!evs.length) return;
    var M=['janv.','févr.','mars','avr.','mai','juin','juil.','août','sept.','oct.','nov.','déc.'];
    var now=new Date(); now.setHours(0,0,0,0);
    var d=now.getDay(), start=new Date(now), end=new Date(now);
    if(d>=1&&d<=4) start.setDate(now.getDate()+5-d);
    end.setDate(now.getDate()+(7-d)%7);
    var sports=[];
    var items=evs.map(function(e){
      var tag=e.querySelector('.tag'), hr=e.querySelector('.hr'), sp=tag?tag.textContent.trim():'';
      if(tag&&hr&&window.matchMedia('(max-width:600px)').matches) hr.appendChild(tag);
      if(sp&&sports.indexOf(sp)<0) sports.push(sp);
      var b=e.querySelector('.dd b'), m=e.querySelector('.dd b+span'), date=null;
      if(b&&m&&M.indexOf(m.textContent.trim())>=0){
        var mo=M.indexOf(m.textContent.trim()); date=new Date(now.getFullYear(),mo,+b.textContent);
        if(date<now-180*864e5) date.setFullYear(date.getFullYear()+1);
      }
      return {e:e,sp:sp,we:!!date&&date>=start&&date<=end};
    });
    var empty=document.createElement('p'); empty.className='note tbx-empty tbx-off'; empty.textContent='Aucun rendez-vous pour ce choix.';
    evs[0].parentNode.insertBefore(empty,evs[0]);
    function apply(){
      var n=0; items.forEach(function(i){
        var ok=(opened.agw!=='we'||i.we)&&(opened.ags==='all'||!opened.ags||i.sp===opened.ags);
        i.e.classList.toggle('tbx-off',!ok); if(ok)n++; });
      empty.classList.toggle('tbx-off',n>0);
    }
    var w=chips(root,'Période',[['all','Tous les rendez-vous'],['we','Ce week-end']],'agw',apply);
    var s=chips(root,'Sport',[['all','Tous les sports']].concat(sports.map(function(x){return [x,x]})),'ags',apply);
    w.nav.style.marginBottom='8px';
    var first=evs[0].closest('section'); first.parentNode.insertBefore(w.nav,first); first.parentNode.insertBefore(s.nav,first);
    w.paint(); s.paint();
  }
  /* Foot amateur : un niveau à la fois */
  function amateur(root){
    var blocks=[].slice.call(root.querySelectorAll('.block')), recits=0;
    var items=blocks.map(function(b){
      if(b.classList.contains('recit')) recits++;
      var h=((b.querySelector(':scope>h3')||{}).textContent||'');
      var cat=recits>1?'fem':/^(Coupe|La suite de la Coupe|Le suivi des petits)/.test(h)?'coupe':/^National/.test(h)?'nat':/^R1/.test(h)?'r1':/^R[23]/.test(h)?'reg':'';
      return {e:b,cat:cat};
    });
    var list=[['all','Tout'],['coupe','Coupe de France'],['nat','National'],['r1','Régional 1'],['reg','Régional 2 et 3'],['fem','Féminines']]
      .filter(function(c){return c[0]==='all'||items.some(function(i){return i.cat===c[0]})});
    var femTitle=[].filter.call(root.querySelectorAll('h3.sec-title'),function(h){return /féminin/i.test(h.textContent)})[0];
    var c=chips(root,'Niveau',list,'am',function(v){
      items.forEach(function(i){ i.e.classList.toggle('tbx-off',v!=='all'&&i.cat!==v) });
      if(femTitle) femTitle.classList.toggle('tbx-off',v!=='all'&&v!=='fem');
    });
    var head=root.querySelector('.head'); if(head) head.parentNode.insertBefore(c.nav,head.nextSibling);
    c.paint();
  }
  function safe(){ try{tidy()}catch(e){ if(window.console) console.warn('tbx',e) } }
  /* Un club suivi depuis sa page /club/… : les notifications déjà activées reprennent la liste à l'ouverture de l'accueil */
  try{ if(typeof syncPushClubs==='function') syncPushClubs().catch(function(){}) }catch(e){}
  new MutationObserver(safe).observe(view,{childList:true});
  safe();
})();
</script>
HTML;
}
