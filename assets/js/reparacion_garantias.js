/** SmartCell ERP - Centro de garantías, interfaz simplificada */
(() => {
  'use strict';
  const root = document.getElementById('moduloGarantias');
  if (!root) return;
  const $ = id => document.getElementById(id);
  const API = '../api/reparacion_garantias.php';
  const states = {vigente:'Vigente',vencida:'Vencida',pendiente:'Por iniciar',anulada:'Anulada',sin_garantia:'Sin garantía'};
  const types = {reparacion:'Reparación',fabrica:'Fábrica',tienda:'Tienda'};
  const modes = {automatico:'Automático (por fechas)',vigente:'Vigente',pendiente:'Por iniciar',vencida:'Vencida',anulada:'Anulada'};
  const repairStates = {recibido:'Recibido',en_reparacion:'En reparación',en_observacion:'En observación',reparado:'Reparado',entregado:'Entregado',listo:'Listo para entrega'};
  let rows = [], chosen = null, source = null, csrf = '', canEdit = false;
  let page = 1, pages = 1, today = '', request = 0, selectionRequest = 0, saving = false, delay;
  function element(tag, text, cls) {
    const e = document.createElement(tag);
    if (text != null) e.textContent = String(text);
    if (cls) e.className = cls;
    return e;
  }
  function dateOnly(value) { return String(value || '').slice(0,10); }
  function dateLabel(value) {
    const s = dateOnly(value);
    return /^\d{4}-\d{2}-\d{2}$/.test(s) ? s.split('-').reverse().join('/') : '—';
  }
  function addDays(value, days) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return '';
    const d = new Date(value + 'T00:00:00Z');
    if (!Number.isFinite(d.getTime())) return '';
    d.setUTCDate(d.getUTCDate() + days);
    return d.getUTCFullYear() <= 9999 ? d.toISOString().slice(0,10) : '';
  }
  function notice(text, error = false, local = false) {
    const box = $(local ? 'garFormAviso' : 'garAviso');
    box.textContent = text; box.dataset.error = String(error); box.hidden = !text;
  }
  async function ask(params = {}, method = 'GET', body) {
    const query = new URLSearchParams(params).toString();
    const opts = {method, credentials:'same-origin', cache:'no-store'};
    if (body !== undefined) {
      opts.headers = {'Content-Type':'application/json','X-CSRF-Token':csrf};
      opts.body = JSON.stringify(body);
    }
    let response;
    try { response = await fetch(API + (query ? '?' + query : ''), opts); }
    catch (_) { throw new Error('Sin conexión. Comprueba Apache y vuelve a intentar.'); }
    const data = await response.json().catch(() => null);
    if (!response.ok || data?.status !== 'ok') throw new Error(data?.message || `Error del servidor (${response.status}). Revisa tu sesión.`);
    return data;
  }
  function button(text, fn, cls='gar-link') {
    const b = element('button',text,cls); b.type='button'; b.addEventListener('click',fn); return b;
  }
  function closeEditor(force=false) {
    if (saving && !force) return;
    ++selectionRequest; chosen = null; source = null;
    $('garPanelForm').hidden = true; $('garForm').hidden = true;
  }
  function duration() {
    if (!chosen || source || chosen.warranty_id) return;
    if ($('garDuracion').value !== 'custom') $('garFin').value = addDays($('garInicio').value, Number($('garDuracion').value));
  }
  function setFormMode(mode, candidate = null) {
    const editing = mode === 'edit';
    source = mode === 'return' ? candidate : null;
    const linkedEdit = editing && !!Number(chosen.source_repair_id);
    const locked = !!source || linkedEdit;
    $('garTipo').disabled = locked;
    $('garInicio').readOnly = locked; $('garFin').readOnly = locked;
    $('garDuracionWrap').hidden = editing || !!source;
    $('garConfirmWrap').hidden = !source;
    $('garConfirmar').required = !!source; $('garConfirmar').checked = false;
    $('garCobertura').hidden = !locked;
    $('garForm').hidden = false;
    notice('',false,true);
    if (editing) {
      $('garTipo').value = chosen.warranty_type || 'reparacion';
      $('garInicio').value = dateOnly(chosen.starts_on); $('garFin').value = dateOnly(chosen.ends_on);
      $('garNotas').value = chosen.coverage_notes || '';
      $('garGuardar').textContent = 'Guardar cambios';
      $('garAyuda').textContent = linkedEdit ? 'Se conserva la cobertura heredada y su origen.' : 'Los cambios se guardan en la garantía existente.';
      $('garCobertura').textContent = linkedEdit ? `Cobertura heredada de la reparación ID ${chosen.source_repair_id}.` : '';
    } else if (source) {
      $('garTipo').value = source.warranty_type;
      $('garInicio').value = dateOnly(source.starts_on); $('garFin').value = dateOnly(source.ends_on);
      $('garGuardar').textContent = 'Atender por garantía';
      $('garAyuda').textContent = 'Se respeta el vencimiento original; no se amplía la cobertura.';
      $('garCobertura').textContent = `Cobertura de ${source.source_repair_code} · hasta ${dateLabel(source.ends_on)}`;
    } else {
      $('garTipo').value = 'reparacion'; $('garDuracion').value = '30';
      $('garInicio').value = today; duration();
      $('garGuardar').textContent = 'Registrar garantía';
      $('garAyuda').textContent = 'Una garantía por orden. Las fechas se pueden ajustar.';
    }
  }
  async function candidates(row, token) {
    const box = $('garSugerenciasResultado');
    $('garSugerencias').hidden = false; $('garNueva').hidden = true;
    box.textContent = 'Buscando garantías vigentes…';
    try {
      const data = await ask({action:'suggestions',repair_id:String(row.repair_id)});
      if (token !== selectionRequest) return;
      const list = Array.isArray(data.data) ? data.data : [];
      box.replaceChildren();
      if (!list.length) {
        box.textContent = 'No se encontraron coincidencias vigentes. Puedes emitir una garantía nueva.';
        setFormMode('new'); return;
      }
      box.append(element('p', 'Selecciona una cobertura anterior o crea una garantía independiente.','gar-candidate-intro'));
      list.forEach(item => {
        const card = element('div',null,'gar-candidato');
        const text = element('div');
        text.append(element('strong',item.source_repair_code), element('p', `${item.device_description} · ${types[item.warranty_type] || 'Garantía'} · vence ${dateLabel(item.ends_on)}`));
        card.append(text, button('Usar cobertura',() => {
          if (saving || token !== selectionRequest) return;
          setFormMode('return',item);
          $('garConfirmar').focus();
          box.querySelectorAll('.gar-candidato').forEach(c => c.classList.toggle('gar-chosen', c === card));
        },'gar-link gar-candidate-button'));
        box.append(card);
      });
      $('garNueva').hidden = false;
    } catch (error) {
      if (token !== selectionRequest) return;
      box.replaceChildren(element('p',error.message),button('Reintentar',()=>{ if(!saving) candidates(row,++selectionRequest); }));
      $('garNueva').hidden = false;
    }
  }
  function select(row) {
    if (!canEdit || saving) return;
    const token = ++selectionRequest;
    chosen = row; source = null;
    $('garForm').reset(); $('garForm').hidden = true;
    $('garPanelForm').hidden = false;
    $('garSugerencias').hidden = true; $('garNueva').hidden = true;
    $('garTituloForm').textContent = row.warranty_id ? 'Editar garantía' : 'Atender garantía';
    const selected = $('garSeleccion'); selected.replaceChildren();
    const details = element('div');
    details.append(element('strong',row.client_name || 'Cliente sin nombre'), element('p',`${row.device_description || 'Equipo'} · ${row.repair_code} · ID ${row.repair_id}`));
    selected.append(details,element('span',states[row.warranty_status] || 'Sin garantía','gar-normal-badge'));
    if (row.warranty_id) setFormMode('edit'); else candidates(row,token);
    $('garPanelForm').scrollIntoView({behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'start'});
  }
  function render() {
    const list = $('garTabla'); list.replaceChildren();
    if (!rows.length) { list.append(element('p','No se encontraron reparaciones. Prueba otro filtro.','gar-empty')); return; }
    rows.forEach(row => {
      const priority = Number(row.priority) || 0;
      const card = element('article',null,'gar-record gar-row-animated' + (priority===2?' gar-return':priority===1?' gar-priority':''));
      const info = element('div',null,'gar-record-main');
      info.append(element('strong',row.client_name || 'Cliente sin nombre'),element('p',row.device_description || 'Equipo no especificado'),element('small',`${row.repair_code} · ID ${row.repair_id}`));
      const status = element('div',null,'gar-record-state');
      const chip = element('span',states[row.warranty_status] || 'Sin garantía','gar-chip'); chip.dataset.state = row.warranty_status || 'sin_garantia';
      status.append(chip);
      if (row.warranty_id) {
        const typeTag=element('span',types[row.warranty_type] || 'Tipo no especificado','gar-type');
        typeTag.dataset.type=row.warranty_type || ''; status.append(typeTag);
        status.append(element('small',Number(row.is_void)===1 || row.manual_status ? 'Estado manual' : 'Estado automático'));
      }
      status.append(element('small',repairStates[row.repair_status] || String(row.repair_status || '—').replace(/_/g,' ')),element('small',row.ends_on?`Vence: ${dateLabel(row.ends_on)}`:'Sin cobertura registrada'));
      const priorityBox = element('div',null,'gar-record-priority');
      const badge = element('span',priority===2?'Retorno por garantía':priority===1?'Prioridad alta':'Normal',priority===2?'gar-return-badge':priority===1?'gar-priority-badge':'gar-normal-badge');
      if (priority===2) badge.prepend(element('span',null,'gar-pulse-dot'));
      priorityBox.append(badge);
      const actions = element('div',null,'gar-record-actions');
      if (canEdit) {
        actions.append(button(row.warranty_id?'Editar':'Seleccionar equipo',()=>select(row),row.warranty_id?'gar-link':'gar-btn'));
        if (row.warranty_id) {
          const control=element('label',null,'gar-status-control');
          control.append(element('span','Cambiar estado'));
          const selectMode=element('select');
          selectMode.setAttribute('aria-label',`Cambiar estado de ${row.repair_code}`);
          for(const [value,label] of Object.entries(modes)) {
            const opt=element('option',label); opt.value=value; selectMode.append(opt);
          }
          const currentMode=Number(row.is_void)===1?'anulada':(modes[row.manual_status]?row.manual_status:'automatico');
          selectMode.value=currentMode;
          selectMode.addEventListener('change',()=>changeStatus(row,selectMode,currentMode));
          control.append(selectMode); actions.append(control);
        }
      }
      card.append(info,status,priorityBox,actions); list.append(card);
    });
  }
  function busy(value) {
    saving = value;
    ['garGuardar','garCerrar','garNueva'].forEach(id=>$(id).disabled=value);
    root.querySelectorAll('.gar-record-actions button,.gar-record-actions select,.gar-candidate-button').forEach(b=>b.disabled=value);
  }
  async function load() {
    const token = ++request;
    $('garActualizar').disabled=true; $('garTabla').setAttribute('aria-busy','true');
    try {
      const data = await ask({q:$('garBuscar').value.trim(),estado:$('garFiltro').value,tipo:$('garFiltroTipo').value,pagina:String(page)});
      if (token!==request) return;
      rows = Array.isArray(data.data)?data.data:[];
      canEdit = data.can_edit===true; csrf=data.csrf_token || '';
      if (!canEdit) closeEditor(true);
      const meta=data.meta || {}, total=meta.totales || {};
      today = dateOnly(meta.hoy);
      if (!today) { const now=new Date(); today=`${now.getFullYear()}-${String(now.getMonth()+1).padStart(2,'0')}-${String(now.getDate()).padStart(2,'0')}`; }
      for (const [id,key] of [['garRetornos','retornos'],['garVigentes','vigente'],['garPorVencer','por_vencer'],['garVencidas','vencida']]) $(id).textContent=Number(total[key]||0).toLocaleString('es-PE');
      page=Number(meta.pagina)||1; pages=Number(meta.paginas)||1;
      $('garPaginaInfo').textContent=`Página ${page} de ${pages} · ${Number(meta.total_filtrado || 0)} resultados`;
      $('garAnterior').disabled=page<=1; $('garSiguiente').disabled=page>=pages;
      root.querySelectorAll('[data-filter]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.filter===$('garFiltro').value)));
      render(); if (saving) busy(true);
    } catch (error) {
      if (token!==request) return;
      rows=[]; canEdit=false; csrf=''; closeEditor(true);
      $('garTabla').textContent='No se pudieron cargar las reparaciones.';
      $('garAnterior').disabled=true; $('garSiguiente').disabled=true;
      notice(error.message,true);
    } finally { if(token===request){$('garActualizar').disabled=false;$('garTabla').removeAttribute('aria-busy');} }
  }
  async function changeStatus(row, control, previous) {
    const mode=control.value;
    if (saving || !canEdit) {control.value=previous;return;}
    if(mode===previous) return;
    if (!window.confirm(`¿Cambiar el estado a ${modes[mode]}? No se modificarán las fechas.`)) {control.value=previous;return;}
    busy(true);
    try {
      const result=await ask({},'PUT',{action:'set_status',warranty_id:Number(row.warranty_id),manual_status:mode});
      closeEditor(true); notice(result.message); page=1; await load();
    } catch(error){control.value=previous;notice(error.message,true);} finally{busy(false);}
  }
  $('garForm').addEventListener('submit',async event=>{
    event.preventDefault(); if(!chosen || !canEdit || saving) return;
    if (!$('garForm').reportValidity()) return;
    const start=$('garInicio').value, end=$('garFin').value;
    if (!start || !end || end<start) {notice('Revisa las fechas de cobertura.',true,true);return;}
    const editing=!!Number(chosen.warranty_id);
    const payload={repair_id:Number(chosen.repair_id),source_repair_id:editing?(Number(chosen.source_repair_id)||null):(source?Number(source.source_repair_id):null),confirm_same_device:!!source&&$('garConfirmar').checked,warranty_type:$('garTipo').value,starts_on:start,ends_on:end,coverage_notes:$('garNotas').value.trim()};
    if(editing){payload.action='update';payload.warranty_id=Number(chosen.warranty_id);}
    busy(true);
    try {
      const result=await ask({},editing?'PUT':'POST',payload);
      const linked=!!source; closeEditor(true); notice(result.message);
      clearTimeout(delay); page=1;
      if(linked){$('garBuscar').value='';$('garFiltro').value='todos';$('garFiltroTipo').value='todos';}
      await load(); $('garAviso').scrollIntoView({block:'nearest'});
    } catch(error){notice(error.message,true,true);} finally{busy(false);}
  });
  $('garNueva').addEventListener('click',()=>{if(chosen && !saving){setFormMode('new');$('garSugerenciasResultado').querySelectorAll('.gar-candidato').forEach(c=>c.classList.remove('gar-chosen'));}});
  $('garCerrar').addEventListener('click',()=>closeEditor());
  $('garInicio').addEventListener('change',duration);
  $('garDuracion').addEventListener('change',duration);
  $('garFin').addEventListener('change',()=>{if(!source && chosen && !chosen.warranty_id)$('garDuracion').value='custom';});
  const restart = ()=>{clearTimeout(delay);page=1;load();};
  $('garBuscar').addEventListener('input',()=>{clearTimeout(delay);delay=setTimeout(restart,300);});
  $('garBuscarForm').addEventListener('submit',e=>{e.preventDefault();restart();});
  $('garFiltro').addEventListener('change',restart);
  $('garFiltroTipo').addEventListener('change',restart);
  root.querySelectorAll('[data-filter]').forEach(b=>b.addEventListener('click',()=>{$('garFiltro').value=$('garFiltro').value===b.dataset.filter?'todos':b.dataset.filter;restart();}));
  $('garActualizar').addEventListener('click',()=>{clearTimeout(delay);load();});
  $('garAnterior').addEventListener('click',()=>{if(page>1){clearTimeout(delay);page--;load();}});
  $('garSiguiente').addEventListener('click',()=>{if(page<pages){clearTimeout(delay);page++;load();}});
  load();
})();