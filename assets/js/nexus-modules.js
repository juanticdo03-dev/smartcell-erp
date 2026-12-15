/* Entrega 1: mejora progresiva local. No hace fetch, no cambia formularios ni gestiona modales. */
(() => {
 'use strict';
 const start=()=>{
  if(!document.body.classList.contains('nexus-module'))return;
  const main=document.querySelector('.app-main');if(!main)return;
 const attached=new Map();let sequence=0,improveFrame=0,shortcutReady=false;
 const searchSelector='[data-nx-search]:not([data-nx-search="native"])';
 const visible=el=>el.getClientRects().length&&getComputedStyle(el).visibility!=='hidden'&&getComputedStyle(el).visibility!=='collapse';
 function detach(table,state){
  state.observer?.disconnect();if(state.frame)cancelAnimationFrame(state.frame);state.caption?.remove();
  const described=(table.getAttribute('aria-describedby')||'').split(/\s+/).filter(id=>id&&id!==state.caption?.id);
  if(described.length)table.setAttribute('aria-describedby',described.join(' '));else table.removeAttribute('aria-describedby');
  attached.delete(table);
 }
  function attach(table){
   const previous=attached.get(table);
   if(previous?.region===table.parentElement)return;
   if(previous)detach(table,previous);
   const region=table.parentElement;
   const state={region,caption:null,observer:null,frame:0};attached.set(table,state);
   region.classList.add('nx-table-region');
   if(!region.hasAttribute('role'))region.setAttribute('role','region');
   if(!region.hasAttribute('aria-label'))region.setAttribute('aria-label','Tabla de '+(document.querySelector('.nx-page-header h1')?.textContent.trim()||document.title.split(' · ')[0]));
   if(!region.hasAttribute('tabindex'))region.tabIndex=0;
   if(table.dataset.nxSummary==='off')return;
   const caption=document.createElement('div');caption.className='nx-live-summary';caption.dataset.nxEnhancement='true';caption.id='nx-table-summary-'+(++sequence);caption.setAttribute('role','status');caption.setAttribute('aria-live','polite');
   state.caption=caption;
   region.insertBefore(caption,table);
   const described=(table.getAttribute('aria-describedby')||'').split(/\s+/).filter(Boolean);described.push(caption.id);table.setAttribute('aria-describedby',described.join(' '));
   const update=()=>{
    state.frame=0;const rows=[...table.querySelectorAll('tbody > tr')].filter(row=>!row.hidden&&!row.classList.contains('hidden')&&getComputedStyle(row).display!=='none');
    const status=rows.length===1&&rows[0].querySelector('td[colspan]');
    if(status){const text=status.textContent.trim();
     if(/cargando|consultando|buscando/i.test(text)){caption.dataset.state='loading';caption.textContent='Consultando información…';}
     else if(status.hasAttribute('data-nx-error')||/error|no se pudo|no se pudieron|fall[oó]|respuesta.*inválida/i.test(text)){caption.dataset.state='error';caption.textContent='No se pudo cargar la tabla. Revisa el mensaje para reintentar.';}
     else{caption.dataset.state='empty';caption.textContent=/sin |no hay|ning[uú]n|no se encontr|vac[ií]/i.test(text)?'Sin resultados para esta consulta.':'Información de la tabla';}
    }else{caption.dataset.state='ready';caption.textContent=rows.length===1?'1 fila en esta vista':rows.length+' filas en esta vista';}
   };
   const schedule=()=>{if(!state.frame)state.frame=requestAnimationFrame(update)};
   // Observar la tabla también cubre tbody creados o sustituidos después de cargar.
   state.observer=new MutationObserver(schedule);
   state.observer.observe(table,{childList:true,subtree:true,characterData:true,attributes:true,attributeFilter:['hidden','class','style','data-nx-error']});
   update();
  }
  function shortcut(event){
   if(event.key!=='/'||event.ctrlKey||event.altKey||event.metaKey||event.defaultPrevented||event.isComposing)return;
   const path=event.composedPath();
   if(path.some(target=>target instanceof Element&&(target.closest('input,textarea,select')||target.isContentEditable)))return;
   const modal=[...document.querySelectorAll('dialog[open],[aria-modal="true"],[role="dialog"],[role="alertdialog"],.fixed.inset-0,.swal2-container')].some(visible);
   if(modal)return;
   const search=[...main.querySelectorAll(searchSelector)].find(el=>!el.matches(':disabled')&&!el.closest('[inert]')&&visible(el));
   if(!search)return;
   event.preventDefault();search.focus();
  }
  function improve(node){
   if(!(node instanceof Element))return;
   for(const [table,state]of attached)if(!main.contains(table)||!table.matches('table[data-nx-table]'))detach(table,state);
   if(node.matches('table[data-nx-table]'))attach(node);
   node.querySelectorAll('table[data-nx-table]').forEach(attach);
   node.querySelectorAll('label:not([for])').forEach(label=>{if(label.control)return;const input=label.nextElementSibling;if(input?.matches('input[id],select[id],textarea[id]'))label.htmlFor=input.id});
   // Consultar el campo actual permite reemplazos sin guardar referencias obsoletas.
   main.querySelectorAll('.nx-search-hint[data-nx-enhancement="true"]').forEach(hint=>{if(!hint.parentElement.querySelector(searchSelector))hint.remove()});
   const searches=[...main.querySelectorAll(searchSelector)];
   searches.forEach(search=>{
    const wrapper=search.parentElement;
    if(wrapper.querySelector('.nx-search-hint'))return;
    const hint=document.createElement('p');hint.className='nx-search-hint';hint.dataset.nxEnhancement='true';hint.textContent='Atajo: pulsa / para buscar.';wrapper.appendChild(hint);
   });
   // Etiquetas conserva su atajo y su ayuda nativos.
   if(searches.length&&!shortcutReady){document.addEventListener('keydown',shortcut);shortcutReady=true;}
  }
  improve(main);
  new MutationObserver(()=>{
   if(!improveFrame)improveFrame=requestAnimationFrame(()=>{improveFrame=0;improve(main)});
  }).observe(main,{childList:true,subtree:true,attributes:true,attributeFilter:['data-nx-table','data-nx-search']});
 };
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start,{once:true});else start();
})();
