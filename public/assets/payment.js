'use strict';
(() => {
  const box=document.getElementById('payment-watch');
  if (!box) return;
  let attempts=0;
  const timer=setInterval(async()=>{
    if (++attempts>120) { clearInterval(timer); box.textContent='กดตรวจสถานะล่าสุดเพื่ออัปเดตอีกครั้ง'; return; }
    if (document.hidden) return;
    try {
      const response=await fetch(box.dataset.statusUrl+'?order_id='+encodeURIComponent(box.dataset.orderId),{credentials:'same-origin',cache:'no-store'});
      if(response.status===401){clearInterval(timer);box.textContent='กรุณาเข้าสู่ระบบใหม่เพื่อดูคีย์';return;}
      if(!response.ok)return;
      const state=await response.json();
      if(state.status==='Completed'||state.status==='Cancelled'){clearInterval(timer);location.reload();}
    } catch (_) { /* A lost poll must never be treated as a failed payment. */ }
  },5000);
})();
