(function(){
  var q=document.getElementById('tp-q'),k=document.getElementById('tp-k'),t=document.getElementById('tp-t'),c=document.getElementById('tp-c');
  if(t){
    var body=t.tBodies[0];
    function run(){var s=(q.value||'').toLowerCase().trim(),kk=k.value,n=0;[].forEach.call(body.rows,function(r){if(r.classList.contains('tp-empty'))return;var ok=(!s||r.dataset.q.indexOf(s)>-1)&&(!kk||r.dataset.k===kk);r.hidden=!ok;if(ok)n++});c.textContent=n+' trajet'+(n>1?'s':'')}
    q.addEventListener('input',run);k.addEventListener('change',run);
    var dir={};[].forEach.call(t.querySelectorAll('th button[data-s]'),function(b){b.addEventListener('click',function(){var f=b.dataset.s;dir[f]=!dir[f];var rows=[].slice.call(body.rows).filter(function(r){return !r.classList.contains('tp-empty')});rows.sort(function(a,z){var x=a.dataset[f],y=z.dataset[f];var d=f==='p'?(+x)-(+y):x.localeCompare(y,'fr');return dir[f]?d:-d});rows.forEach(function(r){body.appendChild(r)})})});
  }
  [].forEach.call(document.querySelectorAll('.tp-add fieldset'),function(fs){var s=fs.querySelector('[data-k]'),a=fs.querySelector('[data-city]'),b=fs.querySelector('[data-air]');s.addEventListener('change',function(){var air=s.value==='air';a.hidden=air;a.disabled=air;b.hidden=!air;b.disabled=!air})});
})();
