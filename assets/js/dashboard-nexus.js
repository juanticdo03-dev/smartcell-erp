/* NEXUS: composición y efectos locales. No escribe datos ni consulta endpoints adicionales. */
(() => {
    'use strict';
    const $ = id => document.getElementById(id);
    const body = document.body, hero = $('nexusHero'), effectButton = $('nexusEffects');
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const fine = matchMedia('(hover: hover) and (pointer: fine)');
    const currency = new Intl.NumberFormat('es-PE',{style:'currency',currency:'PEN'});
    const percent = new Intl.NumberFormat('es-PE',{maximumFractionDigits:1,signDisplay:'always'});
    const integer = new Intl.NumberFormat('es-PE');
    const escape = text => String(text ?? '').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    let preferEffects = true, frame = 0, point = null, bounds = null, updateTimer = 0;
    try { preferEffects = localStorage.getItem('smartcell-nexus-effects') !== 'off'; } catch { /* Preferencia opcional. */ }
    function resetPointer() {
        if (frame) cancelAnimationFrame(frame);
        frame = 0; point = null;
        for (const name of ['--nx-rx','--nx-ry']) hero.style.setProperty(name,'0deg');
        for (const name of ['--nx-mx','--nx-my']) hero.style.setProperty(name,'0px');
    }
    function effects() {
        const enabled = preferEffects && !reduced.matches;
        body.classList.toggle('nx-motion-off',!enabled);
        effectButton.setAttribute('aria-pressed',String(enabled));
        effectButton.disabled = reduced.matches;
        effectButton.querySelector('span').textContent = enabled ? 'Efectos: activos' : 'Efectos: reducidos';
        effectButton.title = reduced.matches ? 'Se respeta la preferencia de movimiento reducido del sistema.' : 'Activar o reducir la decoración y el movimiento.';
        if (!enabled) {resetPointer();clearTimeout(updateTimer);body.classList.remove('nx-updated');}
    }
    effectButton.addEventListener('click',()=>{
        preferEffects = !preferEffects;
        try {localStorage.setItem('smartcell-nexus-effects',preferEffects?'on':'off');} catch { /* Sin persistencia. */ }
        effects();
    });
    reduced.addEventListener('change',effects);
    effects();
    hero.addEventListener('pointerenter',()=>{bounds=hero.getBoundingClientRect();},{passive:true});
    hero.addEventListener('pointermove',event=>{
        if (body.classList.contains('nx-motion-off') || document.hidden || !fine.matches || innerWidth <= 700) return;
        point={x:event.clientX,y:event.clientY};
        if (frame) return;
        frame=requestAnimationFrame(()=>{
            frame=0;
            if (!point || !bounds) return;
            const x=Math.max(-1,Math.min(1,(point.x-bounds.left)/bounds.width*2-1));
            const y=Math.max(-1,Math.min(1,(point.y-bounds.top)/bounds.height*2-1));
            hero.style.setProperty('--nx-rx',(-y*5).toFixed(2)+'deg');
            hero.style.setProperty('--nx-ry',(x*6).toFixed(2)+'deg');
            hero.style.setProperty('--nx-mx',(x*7).toFixed(2)+'px');
            hero.style.setProperty('--nx-my',(y*5).toFixed(2)+'px');
        });
    },{passive:true});
    hero.addEventListener('pointerleave',resetPointer,{passive:true});
    document.addEventListener('visibilitychange',()=>{
        body.classList.toggle('nx-page-hidden',document.hidden);
        if (document.hidden) {resetPointer();clearTimeout(updateTimer);body.classList.remove('nx-updated');}
    });
    body.classList.toggle('nx-page-hidden',document.hidden);
    if ('IntersectionObserver' in window) {
        new IntersectionObserver(entries=>body.classList.toggle('nx-ambient-paused',!entries[0].isIntersecting),{threshold:.05}).observe(hero);
    } else {
        body.classList.add('nx-ambient-paused');
    }
    $('nexusExplode').addEventListener('click',()=>{
        const button=$('nexusExplode'), active=button.getAttribute('aria-pressed')!=='true';
        button.setAttribute('aria-pressed',String(active));
        button.querySelector('span').textContent=active?'Unir componentes':'Explorar componentes';
        button.closest('figure').classList.toggle('is-exploded',active);
        $('nexusDeviceStatus').textContent=active?'Capas separadas: pantalla, marco, módulos, batería, placa y carcasa.':'Vista ilustrativa: pantalla, placa, batería y módulos.';
    });
    const steps=[
        'Recepción: registrar el equipo, sus accesorios y el motivo del servicio con el cliente.',
        'Diagnóstico: revisar el equipo e identificar la falla y el trabajo necesario.',
        'Reparación: realizar el trabajo técnico autorizado y registrar sus observaciones.',
        'Pruebas: comprobar el funcionamiento antes de coordinar la entrega.',
        'Entrega: revisar el servicio con el cliente y completar el registro correspondiente.'
    ];
    document.querySelectorAll('[data-lab-step]').forEach(button=>button.addEventListener('click',()=>{
        document.querySelectorAll('[data-lab-step]').forEach(item=>item.setAttribute('aria-pressed',String(item===button)));
        $('nexusLabDescription').textContent=steps[Number(button.dataset.labStep)];
    }));
    function sparkline(values) {
        const min=Math.min(0,...values),max=Math.max(0,...values),range=max-min||1;
        const points=values.map((value,i)=>[5+i*42,47-(value-min)/range*42]);
        const path=points.map((point,i)=>(i?'L':'M')+point.map(n=>n.toFixed(1)).join(' ')).join(' ');
        const baseline=(47-(0-min)/range*42).toFixed(1);
        $('nexusSparkline').setAttribute('d',path);
        $('nexusSparkFill').setAttribute('d',path+` L215 ${baseline} L5 ${baseline} Z`);
    }
    function update(data) {
        // PHP puede omitir los bloques administrativos o usar los paneles actuales del equipo.
        if (!$('nexusPriorities')) return;
        const values=data.graficos.ventas.map(Number), labels=data.graficos.labels;
        const previous=values[3],current=values[4],difference=Math.round((current-previous)*100)/100;
        const direction=difference>0?'up':difference<0?'down':'flat';
        $('nexusTrendTitle').closest('article').dataset.direction=direction;
        $('nexusTrendTitle').textContent=previous===0&&current===0?'Sin movimientos en ambos meses':difference===0?'Sin variación registrada':difference>0?'Subió el importe registrado':'Bajó el importe registrado';
        $('nexusTrendValue').textContent=previous>0?percent.format((current-previous)/previous*100)+' %':'Sin base porcentual';
        $('nexusTrendPeriod').textContent=labels[3]+' → '+labels[4];
        $('nexusTrendDetail').textContent=`${currency.format(previous)} → ${currency.format(current)}. Diferencia: ${difference>0?'+':''}${currency.format(difference)}. Solo meses cerrados.`;
        sparkline(values);
        const low=Number(data.productos_alerta),empty=Number(data.sin_stock),workshop=Number(data.equipos_taller);
        $('nexusPriorities').dataset.severity=empty>0?'urgent':low>0?'warning':'normal';
        $('nexusPriorityStock').textContent=empty>0?`${integer.format(empty)} producto(s) sin stock`:low>0?`${integer.format(low)} producto(s) con stock bajo`:'Sin alertas de reposición';
        $('nexusPriorityRepair').textContent=workshop>0?`${integer.format(workshop)} equipo(s) en taller`:'Sin equipos pendientes en taller';
        const repairs=Array.isArray(data.recientes)?data.recientes.slice(0,5).filter(item=>item&&typeof item==='object'):[];
        const status={recibido:'Recibido',en_reparacion:'En reparación',reparado:'Reparado',entregado:'Entregado'};
        $('nexusRepairQueue').innerHTML=repairs.length?repairs.map(item=>`<div class="nx-repair-item"><div><strong>${escape(item.repair_code)}</strong><small>${escape(item.device_description)}</small></div><span>${escape(status[item.status]||item.status)}</span></div>`).join(''):'<p class="dash-empty">No hay equipos recientes en taller.</p>';
        if (!body.classList.contains('nx-motion-off') && !document.hidden) {
            clearTimeout(updateTimer);body.classList.remove('nx-updated');
            body.classList.add('nx-updated');updateTimer=setTimeout(()=>body.classList.remove('nx-updated'),450);
        }
    }
    document.addEventListener('smartcell:dashboard-data',event=>update(event.detail));
    document.addEventListener('smartcell:dashboard-state',event=>{
        if (event.detail!=='error') return;
        if (!$('nexusPriorities')) return;
        for (const id of ['nexusTrendTitle','nexusTrendValue','nexusTrendPeriod','nexusTrendDetail','nexusPriorityStock','nexusPriorityRepair']) $(id).textContent='Sin información confirmada';
        $('nexusPriorities').dataset.severity='normal';
        $('nexusRepairQueue').innerHTML='<p class="dash-empty">No se pudieron consultar las órdenes. Pulsa Actualizar.</p>';
        $('nexusSparkline').setAttribute('d','');$('nexusSparkFill').setAttribute('d','');
    });
})();
