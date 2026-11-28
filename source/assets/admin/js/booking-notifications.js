/* Canonical human-readable source corresponding to assets/admin/js/booking-notifications.js */
(function(){
    'use strict';
    var cfg=window.WBAMBookingNotifications||{
    }
    ;
    if(!cfg.ajaxUrl||!cfg.nonce)return;
    var key='wbam_booking_notifications_last_id';
    var pendingKey='wbam_booking_notifications_pending';
    var eventKey='wbam_booking_notifications_event';
    var current=parseInt(localStorage.getItem(key)||cfg.latestId||0,10)||0;
    var polling=false;
    if(!localStorage.getItem(key)) localStorage.setItem(key,String(current));
    function isVisible(){
        return document.visibilityState==='visible';
    }
    function isInteractive(){
        return document.visibilityState==='visible' && document.hasFocus();
    }
    function bookingId(booking){
        return parseInt((booking&&booking.id)||0,10)||0;
    }
    function savePending(booking){
        try{
            localStorage.setItem(pendingKey,JSON.stringify({
                id:bookingId(booking),booking:booking,at:Date.now()
            }
            ));
        } catch(e){
        }
    }
    function clearPending(){
        try{
            localStorage.removeItem(pendingKey);
        } catch(e){
        }
    }
    function broadcastBooking(booking){
        try{
            localStorage.setItem(eventKey,JSON.stringify({
                id:bookingId(booking),booking:booking,at:Date.now(),token:String(Date.now())+'-'+Math.random()
            }
            ));
        } catch(e){
        }
    }
    function showPending(){
        if(!isVisible())return;
        try{
            var raw=localStorage.getItem(pendingKey);
            if(!raw)return;
            var p=JSON.parse(raw);
            if(!p||!p.booking){
                clearPending();
                return;
            }
            clearPending();
            toast(p.booking);
        } catch(e){
            clearPending();
        }
    }
    function toast(booking){
        if(!isVisible()){
            savePending(booking);
            return;
        }
        var old=document.querySelector('.wbam-admin-booking-toast');
        if(old) old.remove();
        var box=document.createElement('div');
        box.className='wbam-admin-booking-toast';
        var title=(cfg.texts&&cfg.texts.newBooking)||'New booking received';
        box.innerHTML='<strong>'+title+'</strong><span>'+(booking.reference||'')+' · '+(booking.customer||'')+'</span><div><a class="button button-primary" href="'+(cfg.bookingsUrl||'#')+'">'+((cfg.texts&&cfg.texts.viewBooking)||'View booking')+'</a></div>';
        if(cfg.desktopEnabled && 'Notification' in window && Notification.permission==='default'){
            var btn=document.createElement('button');
            btn.type='button';
            btn.className='button-link';
            btn.textContent=(cfg.texts&&cfg.texts.enableDesktop)||'Enable desktop notifications';
            btn.addEventListener('click',function(){
                Notification.requestPermission().then(function(){
                    btn.remove();
                }
                );
            }
            );
            box.appendChild(btn);
        }
        document.body.appendChild(box);
        /* Start the lifetime only after the toast is actually visible to the admin. */
        var timer=null;
        function arm(){
            if(timer||!box.parentNode||!isInteractive())return;
            timer=setTimeout(function(){
                if(box.parentNode)box.remove();
            }
            ,12000);
        }
        arm();
        function onVis(){
            if(isInteractive())arm();
        }
        document.addEventListener('visibilitychange',onVis,{
            once:true
        }
        );
        window.addEventListener('focus',onVis,{
            once:true
        }
        );
        var tab=document.querySelector('a[href*="page=wbam-bookings"][href*="tab=all"] .wbam-tab-count');
        if(tab){
            tab.classList.add('has-new');
        }
    }
    function desktop(booking){
        if(!cfg.desktopEnabled||!('Notification' in window)||Notification.permission!=='granted')return;
        try{
            var n=new Notification((cfg.texts&&cfg.texts.newBooking)||'New booking received',{
                body:(booking.reference||'')+' · '+(booking.customer||''),tag:'wbam-booking-'+bookingId(booking),renotify:true
            }
            );
            n.onclick=function(){
                window.focus();
                window.location.href=cfg.bookingsUrl||window.location.href;
                n.close();
            }
            ;
        } catch(e){
        }
    }
    function handleBooking(booking){
        broadcastBooking(booking);
        desktop(booking);
        if(isVisible()) toast(booking);
        else savePending(booking);
    }
    function poll(){
        if(polling)return;
        polling=true;
        var data=new FormData();
        data.append('action','wbam_booking_notifications');
        data.append('nonce',cfg.nonce);
        data.append('after_id',String(current));
        fetch(cfg.ajaxUrl,{
            method:'POST',credentials:'same-origin',body:data
        }
        ).then(function(r){
            return r.json();
        }
        ).then(function(res){
            if(!res||!res.success||!res.data)return;
            var latest=parseInt(res.data.latest_id||0,10)||0;
            if(latest>current){
                current=latest;
                localStorage.setItem(key,String(current));
                if(res.data.booking){
                    handleBooking(res.data.booking);
                }
            }
        }
        ).catch(function(){
        }
        ).finally(function(){
            polling=false;
        }
        );
    }
    window.addEventListener('storage',function(e){
        if(e.key===key){
            var id=parseInt(e.newValue||0,10)||0;
            if(id>current)current=id;
        }
        if(e.key===eventKey && e.newValue){
            try{
                var evt=JSON.parse(e.newValue);
                if(evt&&evt.booking){
                    var eid=bookingId(evt.booking);
                    if(eid>current){
                        current=eid;
                        localStorage.setItem(key,String(current));
                    }
                    if(isVisible()) toast(evt.booking);
                    else savePending(evt.booking);
                }
            } catch(err){
            }
        }
        if(e.key===pendingKey && e.newValue && isVisible())showPending();
    }
    );
    document.addEventListener('visibilitychange',function(){
        if(document.visibilityState==='visible'){
            showPending();
            poll();
        }
    }
    );
    window.addEventListener('focus',function(){
        showPending();
        poll();
    }
    );
    /* Check immediately, then continue the lightweight interval while admin pages are open. */
    poll();
    setInterval(poll,12000);
}
)();
