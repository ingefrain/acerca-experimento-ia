document.querySelectorAll('[data-labor-navigation]').forEach(nav=>{
 const close=focus=>nav.querySelectorAll('details[open]').forEach(d=>{d.open=false;if(focus)d.querySelector('summary').focus()});
 nav.querySelectorAll('details').forEach(d=>d.addEventListener('toggle',()=>{if(d.open)nav.querySelectorAll('details').forEach(other=>{if(other!==d)other.open=false})}));
 nav.addEventListener('keydown',e=>{if(e.key==='Escape'){e.preventDefault();close(true)}});document.addEventListener('click',e=>{if(!nav.contains(e.target))close(false)});
});
