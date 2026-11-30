<div class="row g-3">
 <div class="col-lg-5"><div class="card"><div class="card-header"><i class="bi bi-qr-code-scan"></i> Scan student ID card</div><div class="card-body">
  <div id="reader" class="scan-box mb-2"></div>
  <div class="d-flex gap-2 mb-3"><button class="btn btn-teal flex-fill" id="camOn"><i class="bi bi-camera-video"></i> Start camera</button><button class="btn btn-light" id="camOff" disabled>Stop</button></div>
  <form id="manual" class="d-flex gap-2"><input id="code" class="form-control" placeholder="USB scanner / type Student ID" autocomplete="off" autofocus><button class="btn btn-navy">Find</button></form>
  <div class="small text-muted mt-2"><i class="bi bi-info-circle"></i> Phone / laptop camera: press <b>Start camera</b> and allow camera access (needs <b>https://</b>). A USB / Bluetooth barcode scanner works too: keep the cursor in the box and scan.</div>
 </div></div></div>
 <div class="col-lg-7"><div id="result"><div class="card"><div class="card-body text-center text-muted py-5"><i class="bi bi-person-badge fs-1"></i><br>Scan a card to see the student here.</div></div></div>
  <div class="card mt-3"><div class="card-header">Scanned today</div><ul class="list-group list-group-flush" id="history"></ul></div></div>
</div>
<script>
(function(){
 var res=document.getElementById('result'),hist=document.getElementById('history'),cam=null,last='',lastAt=0;
 function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
 function beep(ok){try{var a=new (window.AudioContext||window.webkitAudioContext)(),o=a.createOscillator();o.frequency.value=ok?880:220;o.connect(a.destination);o.start();setTimeout(function(){o.stop();a.close()},ok?120:350)}catch(e){}}
 function show(d){
  if(!d.ok){res.innerHTML='<div class="alert alert-danger"><i class="bi bi-x-octagon-fill"></i> '+esc(d.error)+'</div>';beep(false);return}
  var bad=d.signed===false||d.status!=='active'||d.expired;
  var badge=d.signed===false?'<span class="badge bg-danger">FAKE QR — signature wrong</span>':(d.status!=='active'?'<span class="badge bg-danger">'+esc(d.status)+'</span>':(d.expired?'<span class="badge bg-warning text-dark">Card expired</span>':'<span class="badge bg-success">Valid card</span>'));
  res.innerHTML='<div class="card scan-card '+(bad?'border-danger':'border-success')+'"><div class="card-body d-flex gap-3 flex-wrap">'
   +(d.photo?'<img src="'+esc(d.photo)+'" class="rounded" style="width:110px;height:130px;object-fit:cover">':'<div class="rounded bg-light d-flex align-items-center justify-content-center" style="width:110px;height:130px"><i class="bi bi-person fs-1 text-muted"></i></div>')
   +'<div class="flex-fill"><h4 class="mb-1">'+esc(d.name)+'</h4><div class="mb-2">'+badge+' <span class="badge bg-light text-dark border">'+esc(d.student_no)+'</span> '+(d.gender?'<span class="badge bg-light text-dark border">'+esc(d.gender)+'</span>':'')+'</div>'
   +'<div class="small text-muted">s/o '+esc(d.father)+' · '+esc(d.course)+(d.batch?' · '+esc(d.batch):'')+' · valid upto '+esc(d.valid_upto)+'</div>'
   +'<div class="row g-2 mt-2"><div class="col-4"><div class="stat py-2"><div><div class="v fs-6">'+esc(d.paid)+'</div><div class="l">Paid</div></div></div></div><div class="col-4"><div class="stat py-2"><div><div class="v fs-6 text-danger">'+esc(d.remaining)+'</div><div class="l">Remaining</div></div></div></div>'
   +'<div class="col-4"><div class="stat py-2"><div><div class="v fs-6 '+(d.has_overdue?'text-danger':'')+'">'+esc(d.overdue)+'</div><div class="l">Overdue</div></div></div></div></div>'
   +'<div class="d-flex gap-2 mt-3 flex-wrap"><a class="btn btn-sm btn-outline-primary" href="student_view.php?id='+d.id+'">Open profile</a>'+(d.can_collect?'<a class="btn btn-sm btn-teal" href="collect.php?s='+encodeURIComponent(d.student_no)+'">Collect fee</a>':'')+'</div></div></div></div>';
  beep(!bad);
  var li=document.createElement('li');li.className='list-group-item d-flex small';li.innerHTML='<span>'+esc(d.name)+' <span class="text-muted">'+esc(d.student_no)+'</span></span><span class="ms-auto">'+new Date().toLocaleTimeString()+'</span>';hist.prepend(li);
 }
 function lookup(code){code=String(code||'').trim();if(!code)return;var now=Date.now();if(code===last&&now-lastAt<3000)return;last=code;lastAt=now;
  fetch('scan.php?code='+encodeURIComponent(code),{headers:{'Accept':'application/json'}}).then(function(r){return r.json()}).then(show).catch(function(){show({ok:false,error:'Network error'})})}
 document.getElementById('manual').addEventListener('submit',function(e){e.preventDefault();var i=document.getElementById('code');lookup(i.value);i.value='';i.focus()});
 document.getElementById('camOn').addEventListener('click',function(){
  if(!window.Html5Qrcode){alert('Scanner library could not load. Check the internet connection.');return}
  cam=cam||new Html5Qrcode('reader');
  cam.start({facingMode:'environment'},{fps:10,qrbox:{width:230,height:230}},function(t){lookup(t)},function(){}).then(function(){document.getElementById('camOff').disabled=false;document.getElementById('camOn').disabled=true})
   .catch(function(e){alert('Camera could not start: '+e+'\nAllow camera access in the browser. The site must be opened with https://')});
 });
 document.getElementById('camOff').addEventListener('click',function(){if(cam)cam.stop().then(function(){document.getElementById('camOff').disabled=true;document.getElementById('camOn').disabled=false})});
})();
</script>
