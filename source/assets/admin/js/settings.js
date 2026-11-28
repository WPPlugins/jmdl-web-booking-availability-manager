/* Canonical human-readable source corresponding to assets/admin/js/settings.js */
(function(){
    'use strict';
    var cfg=window.WBAMAdminSettings||{
    }
    ;
    function onReady(fn){
        if(document.readyState==='loading'){
            document.addEventListener('DOMContentLoaded',fn);
        } else{
            fn();
        }
    }
    onReady(function(){
        var thankToggle=document.querySelector('[data-wbam-thank-you-toggle]'), thankWrap=document.querySelector('[data-wbam-thank-you-url-wrap]');
        if(thankToggle&&thankWrap){
            var syncThank=function(){
                thankWrap.hidden=!thankToggle.checked;
            }
            ;
            thankToggle.addEventListener('change',syncThank);
            syncThank();
        }
        var smtpButton=document.getElementById('wbam-smtp-send-test'), smtpRecipient=document.getElementById('wbam-smtp-test-recipient'), smtpResult=document.getElementById('wbam-smtp-test-result');
        if(smtpButton&&smtpRecipient&&smtpResult){
            smtpButton.addEventListener('click',function(){
                smtpButton.disabled=true;
                smtpResult.className='wbam-smtp-test-result is-loading';
                smtpResult.textContent='Sending test email…';
                var data=new URLSearchParams();
                data.append('action','wbam_smtp_test');
                data.append('nonce',String(cfg.smtpNonce||''));
                data.append('recipient',smtpRecipient.value);
                fetch(cfg.ajaxUrl||window.ajaxurl,{
                    method:'POST',headers:{
                        'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'
                    }
                    ,body:data.toString(),credentials:'same-origin'
                }
                ).then(function(r){
                    return r.json();
                }
                ).then(function(payload){
                    var ok=!!payload.success,msg=(payload.data&&payload.data.message)?payload.data.message:(ok?'SMTP test sent.':'SMTP test failed.');
                    smtpResult.className='wbam-smtp-test-result '+(ok?'is-success':'is-error');
                    smtpResult.textContent=msg;
                }
                ).catch(function(){
                    smtpResult.className='wbam-smtp-test-result is-error';
                    smtpResult.textContent='SMTP test failed because the AJAX request could not be completed.';
                }
                ).finally(function(){
                    smtpButton.disabled=false;
                }
                );
            }
            );
        }
        var status=document.getElementById('wbam-notification-permission'), enable=document.getElementById('wbam-enable-desktop-notifications'), test=document.getElementById('wbam-test-desktop-notification'), notifResult=document.getElementById('wbam-notification-test-result');
        if(status&&enable&&test){
            var setResult=function(message,ok){
                if(!notifResult)return;
                notifResult.style.display='block';
                notifResult.style.borderLeftColor=ok?'#00a32a':'#d63638';
                notifResult.textContent=message;
            }
            ;
            var showTestToast=function(){
                var old=document.querySelector('.wbam-admin-booking-toast.wbam-test-toast');
                if(old)old.remove();
                var box=document.createElement('div');
                box.className='wbam-admin-booking-toast wbam-test-toast';
                var strong=document.createElement('strong');
                strong.textContent='WBAM test notification';
                var span=document.createElement('span');
                span.textContent='In-dashboard alerts are working in this browser.';
                box.appendChild(strong);
                box.appendChild(span);
                document.body.appendChild(box);
                setTimeout(function(){
                    if(box.parentNode)box.remove();
                }
                ,12000);
            }
            ;
            var refresh=function(){
                if(!('Notification' in window)){
                    status.textContent='Not supported';
                    enable.disabled=true;
                    test.disabled=false;
                    return;
                }
                status.textContent=Notification.permission;
                enable.disabled=Notification.permission==='granted'||Notification.permission==='denied';
                test.disabled=false;
            }
            ;
            enable.addEventListener('click',function(){
                if(!('Notification' in window)){
                    setResult('Desktop notifications are not supported by this browser.',false);
                    return;
                }
                Notification.requestPermission().then(function(permission){
                    refresh();
                    setResult(permission==='granted'?'Desktop notification permission granted. Use Test notification to verify delivery.':'Desktop notification permission was not granted.',permission==='granted');
                }
                );
            }
            );
            test.addEventListener('click',function(){
                showTestToast();
                if(!('Notification' in window)){
                    setResult('WBAM in-dashboard test shown. Desktop notifications are not supported by this browser.',false);
                    return;
                }
                if(Notification.permission!=='granted'){
                    setResult('WBAM in-dashboard test shown. Desktop notification permission is '+Notification.permission+'.',false);
                    refresh();
                    return;
                }
                try{
                    var n=new Notification('WBAM test notification',{
                        body:'Desktop notifications are working in this browser.',tag:'wbam-test-'+Date.now()
                    }
                    );
                    setResult('WBAM test shown. A desktop notification was also requested from the browser.',true);
                    setTimeout(function(){
                        try{
                            n.close();
                        } catch(e){
                        }
                    }
                    ,10000);
                } catch(e){
                    setResult('WBAM in-dashboard test shown, but the browser desktop notification failed: '+(e&&e.message?e.message:'unknown error'),false);
                }
            }
            );
            refresh();
        }
        var frame, select=document.getElementById('wbam-email-logo-select'), remove=document.getElementById('wbam-email-logo-remove'), field=document.getElementById('wbam-email-logo-url'), preview=document.getElementById('wbam-email-logo-preview');
        if(select&&field&&preview&&window.wp&&wp.media){
            select.addEventListener('click',function(e){
                e.preventDefault();
                if(frame){
                    frame.open();
                    return;
                }
                frame=wp.media({
                    title:'Select Email Logo',button:{
                        text:'Use this logo'
                    }
                    ,multiple:false
                }
                );
                frame.on('select',function(){
                    var a=frame.state().get('selection').first().toJSON();
                    field.value=a.url||'';
                    preview.innerHTML='';
                    if(a.url){
                        var img=document.createElement('img');
                        img.src=a.url;
                        img.alt='';
                        preview.appendChild(img);
                    } else{
                        var empty=document.createElement('span');
                        empty.textContent='No logo selected';
                        preview.appendChild(empty);
                    }
                }
                );
                frame.open();
            }
            );
        }
        if(remove&&field&&preview){
            remove.addEventListener('click',function(e){
                e.preventDefault();
                field.value='';
                preview.innerHTML='';
                var empty=document.createElement('span');
                empty.textContent='No logo selected';
                preview.appendChild(empty);
            }
            );
        }
        document.querySelectorAll('.wbam-email-group-tab').forEach(function(tab){
            tab.addEventListener('click',function(){
                var group=tab.getAttribute('data-email-group');
                document.querySelectorAll('.wbam-email-group-tab').forEach(function(t){
                    var active=t===tab;
                    t.classList.toggle('is-active',active);
                    t.setAttribute('aria-selected',active?'true':'false');
                }
                );
                document.querySelectorAll('.wbam-email-group-panel').forEach(function(panel){
                    panel.hidden=panel.getAttribute('data-email-group-panel')!==group;
                }
                );
            }
            );
        }
        );
        document.querySelectorAll('.wbam-email-template-toggle').forEach(function(toggle){
            toggle.addEventListener('click',function(e){
                e.stopPropagation();
            }
            );
            var input=toggle.querySelector('input[type=checkbox]'), state=toggle.querySelector('.wbam-email-template-state-text');
            if(input&&state){
                input.addEventListener('change',function(){
                    state.textContent=input.checked?'Enabled':'Disabled';
                }
                );
            }
        }
        );
        var emailTestButton=document.getElementById('wbam-email-send-test'), emailTestTemplate=document.getElementById('wbam-email-test-template'), emailTestRecipient=document.getElementById('wbam-email-test-recipient'), emailTestResult=document.getElementById('wbam-email-test-result');
        if(emailTestButton&&emailTestTemplate&&emailTestRecipient&&emailTestResult){
            emailTestButton.addEventListener('click',function(e){
                e.preventDefault();
                emailTestButton.disabled=true;
                emailTestResult.className='wbam-email-test-result is-loading';
                emailTestResult.textContent='Sending test booking email…';
                var data=new URLSearchParams();
                data.append('action','wbam_email_template_test');
                data.append('nonce',String(cfg.emailNonce||''));
                data.append('template',emailTestTemplate.value);
                data.append('recipient',emailTestRecipient.value);
                fetch(cfg.ajaxUrl||window.ajaxurl,{
                    method:'POST',headers:{
                        'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'
                    }
                    ,credentials:'same-origin',body:data.toString()
                }
                ).then(function(r){
                    return r.json();
                }
                ).then(function(payload){
                    var ok=!!payload.success,msg=(payload.data&&payload.data.message)?payload.data.message:(ok?'Test booking email sent.':'Test booking email failed.');
                    emailTestResult.className='wbam-email-test-result '+(ok?'is-success':'is-error');
                    emailTestResult.textContent=msg;
                }
                ).catch(function(){
                    emailTestResult.className='wbam-email-test-result is-error';
                    emailTestResult.textContent='Test booking email failed because the AJAX request could not be completed.';
                }
                ).finally(function(){
                    emailTestButton.disabled=false;
                }
                );
            }
            );
        }
    }
    );
}
());
