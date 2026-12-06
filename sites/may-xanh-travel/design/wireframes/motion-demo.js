(function(){
  var d=document,h=d.documentElement,rm=matchMedia('(prefers-reduced-motion: reduce)').matches;
  h.classList.add('mxt-js');
  /* Hộp lọc: mở sẵn ở desktop */
  var fb=d.querySelector('.fbox');if(fb&&matchMedia('(min-width:1024px)').matches)fb.open=true;
  /* Nút lên đầu trang */
  var b=d.querySelector('.btt');
  if(b){
    var t=function(){b.classList.toggle('is-visible',window.scrollY>600)};
    addEventListener('scroll',t,{passive:true});t();
    b.addEventListener('click',function(){
      scrollTo({top:0,behavior:rm?'auto':'smooth'});
      var m=d.getElementById('main');if(m)m.focus({preventScroll:true});
    });
  }
  if(rm)return;
  /* Scroll reveal (không áp dụng cho hero / form tìm chuyến) */
  var els=[].slice.call(d.querySelectorAll('.mxt-reveal'));
  if('IntersectionObserver' in window){
    var io=new IntersectionObserver(function(es){es.forEach(function(e){
      if(e.isIntersecting){e.target.classList.add('is-in');io.unobserve(e.target)}
    })},{rootMargin:'0px 0px -8% 0px'});
    els.forEach(function(el,i){el.style.transitionDelay=(i%4)*60+'ms';io.observe(el)});
  }else els.forEach(function(el){el.classList.add('is-in')});
  /* Parallax nền (biên độ <= 14% chiều cao khung) */
  var ps=[].slice.call(d.querySelectorAll('[data-parallax]')),tick=false;
  function p(){tick=false;ps.forEach(function(el){
    var r=el.parentNode.getBoundingClientRect();if(r.bottom<0||r.top>innerHeight)return;
    var y=(r.top+r.height/2-innerHeight/2)*-.12,m=r.height*.14;
    el.style.transform='translate3d(0,'+Math.max(-m,Math.min(m,y))+'px,0)';
  })}
  if(ps.length){addEventListener('scroll',function(){if(!tick){tick=true;requestAnimationFrame(p)}},{passive:true});p()}
})();

(function(){
  var d=document,MN=['Tháng 1','Tháng 2','Tháng 3','Tháng 4','Tháng 5','Tháng 6','Tháng 7','Tháng 8','Tháng 9','Tháng 10','Tháng 11','Tháng 12'],
      WD=['Chủ Nhật','Thứ Hai','Thứ Ba','Thứ Tư','Thứ Năm','Thứ Sáu','Thứ Bảy'],T0=new Date(2026,11,4);
  function p2(n){return(n<10?'0':'')+n}
  function fmt(x){return p2(x.getDate())+'/'+p2(x.getMonth()+1)+'/'+x.getFullYear()}
  function parse(s){var m=/^(\d\d)\/(\d\d)\/(\d{4})$/.exec(s||'');return m?new Date(+m[3],+m[2]-1,+m[1]):null}
  function month(y,m,sel,rng){
    var f=new Date(y,m,1),lead=(f.getDay()+6)%7,n=new Date(y,m+1,0).getDate(),h='<div class="dp-m"><div class="dp-h"><button type="button" class="dp-nav" data-n="-1" aria-label="Tháng trước">‹</button><strong>'+MN[m]+', '+y+'</strong><button type="button" class="dp-nav" data-n="1" aria-label="Tháng sau">›</button></div><div class="dp-g" role="grid">';
    ['T2','T3','T4','T5','T6','T7','CN'].forEach(function(w){h+='<span class="dp-w">'+w+'</span>'});
    for(var i=0;i<lead;i++)h+='<span class="dp-sp"></span>';
    for(var k=1;k<=n;k++){var x=new Date(y,m,k),c='dp-d',dis=x<T0;
      if(sel&&+x===+sel)c+=' is-sel';else if(rng&&rng[0]&&rng[1]&&x>rng[0]&&x<rng[1])c+=' in-range';
      if(+x===+T0)c+=' is-today';
      h+='<button type="button" class="'+c+'" data-v="'+fmt(x)+'" aria-label="'+WD[x.getDay()]+', '+fmt(x)+'"'+(dis?' disabled':'')+'>'+k+'</button>'}
    return h+'</div></div>'}
  var cur=null;
  function close(){if(cur){cur.el.remove&&cur.el.remove();if(cur.dlg){cur.el.close&&cur.el.close()}var i=cur.input;cur=null;i.focus({preventScroll:true})}}
  function open(inp){
    if(cur)close();
    var narrow=matchMedia('(max-width:767px)').matches,v=parse(inp.value)||(inp.dataset.role==='ret'&&parse(inp.form.querySelector('[data-role=dep]').value))||T0,
        st={y:v<T0?T0.getFullYear():v.getFullYear(),m:v<T0?T0.getMonth():v.getMonth(),input:inp,dlg:narrow},el;
    function draw(){
      var dep=parse(inp.form.querySelector('[data-role=dep]').value),ret=parse((inp.form.querySelector('[data-role=ret]')||{}).value),sel=parse(inp.value),rng=[dep,ret],h='';
      if(narrow){for(var i=0;i<4;i++){var dt=new Date(st.y,st.m+i,1);h+=month(dt.getFullYear(),dt.getMonth(),sel,rng).replace(/<button type="button" class="dp-nav"[^>]*>[^<]*<\/button>/g,'<span style="width:44px"></span>')}
        el.querySelector('.dp-body').innerHTML=h}
      else{var a=month(st.y,st.m,sel,rng),b=new Date(st.y,st.m+1,1);el.innerHTML=a+month(b.getFullYear(),b.getMonth(),sel,rng);
        var navs=el.querySelectorAll('.dp-nav');navs[0].classList.toggle('is-hidden',st.y===T0.getFullYear()&&st.m<=T0.getMonth());navs[1].classList.add('is-hidden');navs[2].classList.add('is-hidden')}}
    if(narrow){el=d.createElement('dialog');el.className='dp-dlg';el.setAttribute('aria-label','Chọn ngày');
      el.innerHTML='<div class="dp-top"><span>Chọn ngày</span><button type="button" class="dp-nav" data-x aria-label="Đóng">✕</button></div><div class="dp-body"></div><div class="dp-foot"><button type="button" class="btn btn-cta btn-block" data-x>Xong</button></div>';
      d.body.appendChild(el);el.showModal()}
    else{el=d.createElement('div');el.className='dp';el.setAttribute('role','dialog');el.setAttribute('aria-label','Chọn ngày');d.body.appendChild(el);
      var r=inp.getBoundingClientRect();el.style.top=(scrollY+r.bottom+8)+'px';el.style.left=Math.max(12,Math.min(scrollX+r.left,innerWidth-660))+'px'}
    cur={el:el,input:inp,dlg:narrow};draw();
    el.addEventListener('click',function(e){var t=e.target.closest('button');if(!t)return;
      if(t.dataset.x!==undefined){close();return}
      if(t.dataset.n){st.m+=+t.dataset.n;if(st.m<0){st.m=11;st.y--}if(st.m>11){st.m=0;st.y++}draw();return}
      if(t.dataset.v){inp.value=t.dataset.v;inp.dispatchEvent(new Event('change',{bubbles:true}));
        var rt=inp.form.querySelector('[data-role=ret]');if(inp.dataset.role==='dep'&&rt&&!narrow){close();setTimeout(function(){rt.focus();open(rt)},0)}else if(!narrow)close();else draw()}});
    el.addEventListener('keydown',function(e){if(e.key==='Escape'){e.preventDefault();close()}});
  }
  d.addEventListener('click',function(e){var i=e.target.closest('[data-date]');if(i&&!cur)open(i);else if(cur&&!cur.el.contains(e.target)&&!e.target.closest('[data-date]'))close()});
  d.addEventListener('focusin',function(e){if(e.target.matches&&e.target.matches('[data-date]')&&!cur&&e.target.dataset.auto!=='0')open(e.target)});
  d.addEventListener('input',function(e){var t=e.target;if(t.matches&&t.matches('[data-date]')){var v=t.value.replace(/[^\d]/g,'').slice(0,8),o='';
    for(var i=0;i<v.length;i++){if(i===2||i===4)o+='/';o+=v[i]}t.value=o}});
  d.addEventListener('click',function(e){var b=e.target.closest('.add-ret');if(b){var r=b.closest('.sf').querySelector('input[value=return]');if(r){r.checked=true;var x=b.closest('.sf').querySelector('[data-role=ret]');x&&x.focus()}}});
})();
