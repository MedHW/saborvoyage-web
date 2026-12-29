/* Photos : si le CDN en bloque une au hasard (page « vérification du navigateur » au lieu de l'image),
   on la redemande jusqu'à 2 fois, puis on laisse un fond doux plutôt qu'un trou. */
(function(){
  var DELAY=[1200,3500];
  function real(i){return i&&i.tagName==='IMG'&&i.getAttribute('src')&&!/^data:/i.test(i.getAttribute('src'))}
  function retry(i){
    if(!real(i))return;
    var n=+(i.dataset.svTry||0);
    i.classList.add('sv-img-wait');
    if(n>=DELAY.length)return;
    i.dataset.svTry=n+1;
    if(!i.dataset.svSrc)i.dataset.svSrc=i.getAttribute('src');
    setTimeout(function(){
      var u=i.dataset.svSrc;
      i.src=u+(u.indexOf('?')<0?'?':'&')+'r='+(n+1);
    },DELAY[n]);
  }
  window.addEventListener('error',function(e){var t=e.target;if(t&&t.tagName==='IMG')retry(t)},true);
  document.addEventListener('load',function(e){var t=e.target;if(t&&t.tagName==='IMG')t.classList.remove('sv-img-wait')},true);
  document.addEventListener('DOMContentLoaded',function(){
    var l=document.images;
    for(var k=0;k<l.length;k++)if(l[k].complete&&l[k].naturalWidth===0)retry(l[k]);
  });
})();
