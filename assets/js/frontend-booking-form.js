/* Canonical human-readable source corresponding to assets/js/frontend-booking-form.js */
(function(){
    'use strict';
    var cfg=window.WBAMBookingForm||{
    }
    ;
    function money(value,currency){
        var n=Number(value||0);
        try{
            return new Intl.NumberFormat(undefined,{
                style:'currency',currency:currency||cfg.currency||'PHP'
            }
            ).format(n);
        } catch(e){
            return (currency||'PHP')+' '+n.toFixed(2);
        }
    }
    function request(path,method,body){
        var headers={
            'Content-Type':'application/json'
        }
        ;
        if(cfg.nonce){
            headers['X-WP-Nonce']=cfg.nonce;
        }
        return fetch((cfg.restRoot||'/wp-json/wbam/v1/')+path,{
            method:method||'GET',headers:headers,credentials:'same-origin',body:body?JSON.stringify(body):undefined
        }
        ).then(function(r){
            return r.json().catch(function(){
                return{
                }
                ;
            }
            ).then(function(j){
                if(!r.ok){
                    var err=new Error(j.message||'Request failed.');
                    err.data=j;
                    throw err;
                }
                return j;
            }
            );
        }
        );
    }
    function dispatchBookingEmails(booking){
        var d=booking&&booking.email_dispatch;
        if(!booking||!booking.id||!d||!d.token||!cfg.ajaxUrl)return Promise.resolve();
        function send(audience){
            var form=new FormData();
            form.append('action','wbam_dispatch_email_event');
            form.append('booking_id',String(booking.id));
            form.append('event',String(d.event||'created'));
            form.append('token',String(d.token));
            form.append('audience',audience);
            return fetch(cfg.ajaxUrl,{
                method:'POST',credentials:'same-origin',body:form
            }
            ).catch(function(){
                return null;
            }
            );
        }
        return send('admin').then(function(){
            return send('customer');
        }
        );
    }
    function randomKey(){
        if(window.crypto&&crypto.getRandomValues){
            var a=new Uint8Array(24);
            crypto.getRandomValues(a);
            return Array.prototype.map.call(a,function(x){
                return x.toString(16).padStart(2,'0');
            }
            ).join('');
        }
        return 'wbam-'+Date.now()+'-'+Math.random().toString(36).slice(2)+Math.random().toString(36).slice(2);
    }
    function isoToday(){
        var d=new Date(),m=String(d.getMonth()+1).padStart(2,'0'),day=String(d.getDate()).padStart(2,'0');
        return d.getFullYear()+'-'+m+'-'+day;
    }
    function parseISO(value){
        var p=String(value||'').split('-').map(Number);
        return p.length===3?new Date(p[0],p[1]-1,p[2]):null;
    }
    function formatDate(value){
        var d=parseISO(value);
        if(!d)return value;
        try{
            return new Intl.DateTimeFormat(undefined,{
                month:'long',day:'numeric',year:'numeric'
            }
            ).format(d);
        } catch(e){
            return value;
        }
    }
    function initCalendarTooltips(){
        if(document.getElementById('wbam-calendar-floating-tooltip'))return;
        var tip=document.createElement('div');
        tip.id='wbam-calendar-floating-tooltip';
        tip.className='wbam-calendar-floating-tooltip';
        tip.setAttribute('role','tooltip');
        document.body.appendChild(tip);
        var active=null;
        function hide(){
            if(active){
                active.removeAttribute('aria-describedby');
                active=null;
            }
            tip.classList.remove('is-visible','is-below');
        }
        function show(el){
            var text=el&&el.getAttribute('data-tooltip');
            if(!text){
                hide();
                return;
            }
            active=el;
            tip.textContent=text;
            tip.classList.add('is-visible');
            tip.classList.remove('is-below');
            var r=el.getBoundingClientRect(),tr=tip.getBoundingClientRect(),left=r.left+(r.width/2)-(tr.width/2),top=r.top-tr.height-10;
            left=Math.max(8,Math.min(left,window.innerWidth-tr.width-8));
            if(top<8){
                top=r.bottom+10;
                tip.classList.add('is-below');
            }
            tip.style.left=Math.round(left)+'px';
            tip.style.top=Math.round(top)+'px';
            el.setAttribute('aria-describedby',tip.id);
        }
        document.addEventListener('mouseover',function(e){
            var el=e.target.closest&&e.target.closest('.wbam-calendar__day[data-tooltip]');
            if(el)show(el);
        }
        );
        document.addEventListener('mouseout',function(e){
            var el=e.target.closest&&e.target.closest('.wbam-calendar__day[data-tooltip]');
            if(el&&!el.contains(e.relatedTarget))hide();
        }
        );
        document.addEventListener('focusin',function(e){
            var el=e.target.closest&&e.target.closest('.wbam-calendar__day[data-tooltip]');
            if(el)show(el);
        }
        );
        document.addEventListener('focusout',function(e){
            var el=e.target.closest&&e.target.closest('.wbam-calendar__day[data-tooltip]');
            if(el)hide();
        }
        );
        window.addEventListener('scroll',hide,true);
        window.addEventListener('resize',hide);
    }
    function psgcFetch(path){
        var base=String(cfg.psgcApi||'').replace(/\/$/,'');
        if(!base)return Promise.reject(new Error('Address data service is unavailable.'));
        return fetch(base+path,{
            method:'GET',mode:'cors',credentials:'omit',headers:{
                'Accept':'application/json'
            }
        }
        ).then(function(r){
            return r.json().catch(function(){
                return{
                }
                ;
            }
            ).then(function(j){
                if(!r.ok){
                    throw new Error((j.error&&j.error.message)||j.message||'Unable to load address data.');
                }
                return j;
            }
            );
        }
        );
    }
    function selectReset(el,label){
        if(!el)return;
        el.innerHTML='';
        var o=document.createElement('option');
        o.value='';
        o.textContent=label;
        el.appendChild(o);
        el.value='';
    }
    function addSelectOption(el,value,label,data){
        var o=document.createElement('option');
        o.value=String(value||'');
        o.textContent=String(label||'');
        if(data){
            Object.keys(data).forEach(function(k){
                o.dataset[k]=String(data[k]==null?'':data[k]);
            }
            );
        }
        el.appendChild(o);
        return o;
    }
    function responseRows(res){
        if(Array.isArray(res))return res;
        return res&&Array.isArray(res.data)?res.data:[];
    }
    function initPhilippineAddress(root,showAlert){
        var province=root.querySelector('[data-customer="province"]'),city=root.querySelector('[data-customer="city"]'),barangay=root.querySelector('[data-customer="barangay"]');
        if(!province||!city||!barangay)return;
        selectReset(province,'Loading provinces…');
        province.disabled=true;
        selectReset(city,'Select province first');
        city.disabled=true;
        selectReset(barangay,'Select city / municipality first');
        barangay.disabled=true;
        psgcFetch('/provinces').then(function(res){
            selectReset(province,'Select province');
            var rows=responseRows(res).slice().sort(function(a,b){
                return String(a.name||'').localeCompare(String(b.name||''));
            }
            );
            rows.forEach(function(row){
                addSelectOption(province,row.code,row.name,{
                    name:row.name,regionCode:row.regionCode||row.region_code||''
                }
                );
            }
            );
            addSelectOption(province,'__ncr__','Metro Manila (NCR)',{
                name:'Metro Manila (NCR)',regionCode:'1300000000'
            }
            );
            province.disabled=false;
        }
        ).catch(function(err){
            selectReset(province,'Unable to load provinces');
            province.disabled=true;
            if(showAlert)showAlert(err.message||'Unable to load Philippine provinces.','error');
        }
        );
        province.addEventListener('change',function(){
            selectReset(city,'Loading cities / municipalities…');
            city.disabled=true;
            selectReset(barangay,'Select city / municipality first');
            barangay.disabled=true;
            var code=this.value;
            if(!code){
                selectReset(city,'Select province first');
                return;
            }
            var path=code==='__ncr__'?'/regions/'+encodeURIComponent('National Capital Region (NCR)')+'/cities-municipalities':'/provinces/'+encodeURIComponent(code)+'/cities-municipalities';
            psgcFetch(path).then(function(res){
                selectReset(city,'Select city / municipality');
                var rows=responseRows(res).slice().sort(function(a,b){
                    return String(a.name||'').localeCompare(String(b.name||''));
                }
                );
                rows.forEach(function(row){
                    addSelectOption(city,row.code,row.name,{
                        name:row.name
                    }
                    );
                }
                );
                city.disabled=false;
            }
            ).catch(function(err){
                selectReset(city,'Unable to load cities / municipalities');
                city.disabled=true;
                if(showAlert)showAlert(err.message||'Unable to load cities / municipalities.','error');
            }
            );
        }
        );
        city.addEventListener('change',function(){
            selectReset(barangay,'Loading barangays…');
            barangay.disabled=true;
            var code=this.value;
            if(!code){
                selectReset(barangay,'Select city / municipality first');
                return;
            }
            psgcFetch('/cities-municipalities/'+encodeURIComponent(code)+'/barangays').then(function(res){
                selectReset(barangay,'Select barangay');
                var rows=responseRows(res).slice().sort(function(a,b){
                    return String(a.name||'').localeCompare(String(b.name||''));
                }
                );
                rows.forEach(function(row){
                    addSelectOption(barangay,row.code,row.name,{
                        name:row.name
                    }
                    );
                }
                );
                barangay.disabled=false;
            }
            ).catch(function(err){
                selectReset(barangay,'Unable to load barangays');
                barangay.disabled=true;
                if(showAlert)showAlert(err.message||'Unable to load barangays.','error');
            }
            );
        }
        );
    }
    function init(root){
        var catalog={
            locations:[],items:[],resources:[],services:[]
        }
        ,formConfig={
        }
        ;
        try{
            catalog=JSON.parse(root.getAttribute('data-catalog')||'{}');
        } catch(e){
        }
        try{
            formConfig=JSON.parse(root.getAttribute('data-form-config')||'{}');
        } catch(e){
        }
        var coreMode=!!formConfig.core_mode;
        var state={
            quote:null,submitting:false,slotRequest:0,dateRequest:0,durationRequest:0,priceRequest:0,dates:[],slots:[],calendarMonth:null,calendarDays:{
            }
        }
        ;
        var q=function(s){
            return root.querySelector(s);
        }
        ,qa=function(s){
            return Array.prototype.slice.call(root.querySelectorAll(s));
        }
        ,field=function(name){
            return q('[data-field="'+name+'"]');
        }
        ;
        var alertBox=q('[data-wbam-alert]'),formHeader=q('.wbam-booking-form__header'),step1=q('[data-step="1"]'),step2=q('[data-step="2"]'),step3=q('[data-step="3"]');
        var dateCalendar=q('[data-date-calendar]'),dateDropdown=q('[data-date-dropdown]'),dateNative=q('[data-date-native]'),dateHelp=q('[data-date-help]'),durationHelp=q('[data-duration-help]');
        var timeGrid=q('[data-time-grid]'),timeDropdown=q('[data-time-dropdown]'),timeHelp=q('[data-time-help]');
        var pricePreview=q('[data-price-preview]'),priceTotal=q('[data-price-total]'),priceNote=q('[data-price-note]');
        var dateStyle=['calendar','dropdown','native'].indexOf(String(cfg.dateSelector))!==-1?String(cfg.dateSelector):'calendar';
        var timeStyle=String(cfg.timeSelector)==='dropdown'?'dropdown':'grid';
        function localBasePrice(){
            var item=findById(catalog.items,field('item_id').value),resource=coreMode?null:findById(catalog.resources,field('resource_id').value),duration=Number(field('duration').value||0),mode='',amount=0;
            if(!item||!duration)return null;
            mode=String(item.price_mode||'per_hour');
            amount=Number(item.price_amount||0);
            if(!coreMode&&resource&&field('option_key').value){
                var row=(resource.options||[]).find(function(o){
                    return String(o.key)===String(field('option_key').value);
                }
                );
                if(row&&String(row.price_source)==='override'){
                    mode=String(row.price_mode||'per_hour');
                    amount=Number(row.price_amount||0);
                }
            }
            var total=mode==='per_hour'?amount*(duration/60):amount;
            return{
                currency:'PHP',base_total:total,grand_total:total
            }
            ;
        }
        function renderPrice(quote,exact){
            state.quote=quote||null;
            if(!pricePreview||!priceTotal||!priceNote)return;
            priceTotal.classList.remove('is-refreshing');
            if(!quote){
                pricePreview.hidden=true;
                priceTotal.textContent='—';
                return;
            }
            pricePreview.hidden=false;
            priceTotal.textContent=money(quote.grand_total!=null?quote.grand_total:quote.base_total,quote.currency||'PHP');
            var serviceTotal=Number(quote.service_total||0);
            priceNote.textContent=serviceTotal>0?'Booking '+money(quote.base_total,quote.currency||'PHP')+' + Add-ons '+money(serviceTotal,quote.currency||'PHP'):exact?'Exact price for the selected date and time.':'Estimated booking price.';
        }
        function localServiceTotal(){
            var total=0;
            qa('[data-service-id]:checked').forEach(function(cb){
                var id=Number(cb.getAttribute('data-service-id')),qty=q('[data-service-qty="'+id+'"]'),service=findById(catalog.services,id),count=Math.max(1,Number(qty&&qty.value||1)),line=service?Number(service.base_price||0)*count:0;
                total+=line;
                var subtotal=q('[data-service-subtotal="'+id+'"]');
                if(subtotal){
                    subtotal.textContent=money(line,'PHP');
                    subtotal.hidden=false;
                }
            }
            );
            qa('[data-service-id]:not(:checked)').forEach(function(cb){
                var id=Number(cb.getAttribute('data-service-id')),subtotal=q('[data-service-subtotal="'+id+'"]');
                if(subtotal){
                    subtotal.textContent=money(0,'PHP');
                    subtotal.hidden=true;
                }
            }
            );
            return total;
        }
        function refreshPrice(){
            localServiceTotal();
            var p=bookingPayload(),requestId=++state.priceRequest;
            if(!p.item_id||(!coreMode&&!p.resource_id)||!p.date||!p.start_time||!p.duration){
                renderPrice(null,false);
                return Promise.resolve();
            }
            if(pricePreview&&pricePreview.dataset.exactReady){
                pricePreview.hidden=false;
                if(priceTotal)priceTotal.classList.add('is-refreshing');
            } else{
                renderPrice(null,false);
            }
            return request('pricing/quote','POST',p).then(function(res){
                if(requestId!==state.priceRequest)return;
                if(res&&res.success&&res.quote){
                    if(pricePreview)pricePreview.dataset.exactReady='1';
                    renderPrice(res.quote,true);
                } else{
                    if(priceTotal)priceTotal.classList.remove('is-refreshing');
                    renderPrice(null,false);
                }
            }
            ).catch(function(){
                if(requestId!==state.priceRequest)return;
                if(priceTotal)priceTotal.classList.remove('is-refreshing');
                if(pricePreview)delete pricePreview.dataset.exactReady;
                renderPrice(null,false);
            }
            );
        }
        function showAlert(msg,type){
            if(!msg){
                alertBox.hidden=true;
                alertBox.textContent='';
                alertBox.className='wbam-booking-alert';
                return;
            }
            alertBox.hidden=false;
            alertBox.textContent=msg;
            alertBox.className='wbam-booking-alert '+(type==='error'?'is-error':type==='success'?'is-success':'');
        }
        var philippineAddressInitialized=false;
        function ensurePhilippineAddress(){
            if(!cfg.philippineAddress||philippineAddressInitialized)return;
            philippineAddressInitialized=true;
            initPhilippineAddress(root,showAlert);
        }
        function option(select,value,label){
            var o=document.createElement('option');
            o.value=String(value);
            o.textContent=label;
            select.appendChild(o);
        }
        function selectorWrap(name){
            return q('[data-selector-field="'+name+'"]');
        }
        function mode(name){
            return String(formConfig['show_'+name]||'auto');
        }
        function setWrap(name,visible){
            var w=selectorWrap(name);
            if(w)w.hidden=!visible;
        }
        function resourceNeedsOption(){
            if(coreMode)return false;
            var r=findById(catalog.resources,field('resource_id').value);
            return !!(r&&(String(r.mode)==='divisible'||(r.options||[]).length));
        }
        function selectionReadyForSchedule(){
            return coreMode?!!field('item_id').value:!!(field('item_id').value&&field('resource_id').value&&(!resourceNeedsOption()||field('option_key').value));
        }
        function selectChoiceCount(sel){
            return Math.max(0,(sel&&sel.options?sel.options.length:0)-1);
        }
        function autoSelectSingle(sel){
            if(sel&&selectChoiceCount(sel)===1&&!sel.value){
                sel.value=String(sel.options[1].value);
            }
        }
        function applySelectorVisibility(){
            var loc=field('location_id'),item=field('item_id'),res=field('resource_id');
            autoSelectSingle(loc);
            autoSelectSingle(item);
            if(!coreMode)autoSelectSingle(res);
            setWrap('location',mode('location')==='show'||(mode('location')==='auto'&&selectChoiceCount(loc)>1));
            setWrap('item',mode('item')==='show'||(mode('item')==='auto'&&selectChoiceCount(item)>1));
            setWrap('resource',!coreMode&&(mode('resource')==='show'||(mode('resource')==='auto'&&selectChoiceCount(res)>1)));
            setWrap('option',false);
            setWrap('quantity',false);
        }
        function resetSelect(select,label){
            select.innerHTML='';
            option(select,'',label);
        }
        function findById(list,id){
            id=Number(id);
            return (list||[]).find(function(x){
                return Number(x.id)===id;
            }
            )||null;
        }
        function populateLocations(){
            var sel=field('location_id');
            resetSelect(sel,'Select location');
            catalog.locations.forEach(function(x){
                option(sel,x.id,x.name);
            }
            );
            if(catalog.locations.length===1){
                sel.value=String(catalog.locations[0].id);
            }
            populateItems();
        }
        function populateItems(){
            var loc=Number(field('location_id').value||0),sel=field('item_id'),items=catalog.items.filter(function(x){
                return !loc||!Number(x.location_id)||Number(x.location_id)===loc;
            }
            );
            resetSelect(sel,'Select item');
            items.forEach(function(x){
                option(sel,x.id,x.name);
            }
            );
            autoSelectSingle(sel);
            applySelectorVisibility();
            if(sel.value){
                resetDurations();
                populateResources();
            } else{
                resetDurations();
                if(field('resource_id')&&field('resource_id').tagName==='SELECT'){
                    resetSelect(field('resource_id'),'Select resource');
                } else if(field('resource_id')){
                    field('resource_id').value='';
                }
                updateResource();
                renderServices();
                resetSchedule();
            }
        }
        function resetDurations(message){
            var sel=field('duration');
            resetSelect(sel,message||'Select available duration');
            sel.disabled=true;
            if(durationHelp)durationHelp.textContent='Select an available date first.';
        }
        function populateResources(){
            var item=findById(catalog.items,field('item_id').value),loc=Number(field('location_id').value||0),sel=field('resource_id'),resources=[];
            resetSelect(sel,'Select resource');
            if(field('option_key')&&field('option_key').tagName==='SELECT'){
                resetSelect(field('option_key'),'Select option');
            } else if(field('option_key')){
                field('option_key').value='';
            }
            var optionField=q('[data-option-field]');
            if(optionField)optionField.hidden=true;
            if(coreMode){
                applySelectorVisibility();
                renderServices();
                resetSchedule();
                if(selectionReadyForSchedule()){
                    loadAvailableDates();
                }
                return;
            }
            if(item){
                resources=catalog.resources.filter(function(r){
                    var itemMatch=(item.resource_ids||[]).map(Number).indexOf(Number(r.id))!==-1;
                    var locationMatch=!loc||!Number(r.location_id)||Number(r.location_id)===loc;
                    return itemMatch&&locationMatch;
                }
                );
                resources.forEach(function(r){
                    option(sel,r.id,r.name);
                }
                );
            }
            autoSelectSingle(sel);
            applySelectorVisibility();
            updateResource();
            renderServices();
            resetSchedule();
            if(selectionReadyForSchedule()){
                loadAvailableDates();
            }
        }
        function updateResource(){
            var r=findById(catalog.resources,field('resource_id').value),optionWrap=q('[data-option-field]'),optionSel=field('option_key'),qtyWrap=q('[data-resource-quantity-field]'),qty=field('resource_quantity'),options=r&&Array.isArray(r.options)?r.options:[],itemId=Number(field('item_id').value||0),requiresOption=!!(r&&String(r.mode)==='divisible');
            if(coreMode){
                if(optionWrap)optionWrap.hidden=true;
                if(qtyWrap)qtyWrap.hidden=true;
                optionSel.value='';
                qty.value='1';
                return;
            }
            options=options.filter(function(o){
                var ids=Array.isArray(o.item_ids)?o.item_ids.map(Number):[];
                return !ids.length||ids.indexOf(itemId)!==-1;
            }
            );
            var hasOptions=options.length>0;
            resetSelect(optionSel,requiresOption?'Select option':'No option required');
            if(hasOptions){
                options.forEach(function(o){
                    option(optionSel,o.key,o.name);
                }
                );
                if(options.length===1){
                    optionSel.value=String(options[0].key);
                }
                optionWrap.hidden=mode('option')==='hide'||(mode('option')==='auto'&&options.length===1);
            } else if(requiresOption){
                optionWrap.hidden=false;
                optionSel.disabled=false;
            } else{
                optionWrap.hidden=true;
            }
            var quantityMode=!!(r&&!requiresOption&&Number(r.total_quantity||1)>1&&['shared','capacity','quantity'].indexOf(String(r.mode))!==-1);
            if(Number(formConfig.resource_quantity||0)>0){
                qty.value=String(formConfig.resource_quantity);
                quantityMode=false;
            } else{
                qty.value='1';
            }
            qtyWrap.hidden=!quantityMode||mode('quantity')==='hide';
            if(r&&quantityMode){
                qty.max=String(Math.max(1,Number(r.total_quantity||1)));
            } else{
                qty.removeAttribute('max');
            }
            if(!quantityMode&&Number(formConfig.resource_quantity||0)<1){
                qty.value='1';
            }
        }
        function renderServices(){
            var item=findById(catalog.items,field('item_id').value),wrap=q('[data-services-wrap]'),box=q('[data-services]');
            box.innerHTML='';
            if(!item){
                wrap.hidden=true;
                return;
            }
            var ids=(item.service_ids||[]).map(Number);
            var services=catalog.services.filter(function(s){
                return ids.indexOf(Number(s.id))!==-1||(s.item_ids||[]).map(Number).indexOf(Number(item.id))!==-1;
            }
            );
            wrap.hidden=!services.length||!field('start_time').value;
            services.forEach(function(s){
                var rule=(s.item_rules||[]).find(function(r){
                    return Number(r.item_id)===Number(item.id);
                }
                )||{
                }
                ;
                var min=Number(rule.min||s.min_quantity||1),max=Number(rule.max||s.max_quantity||0),def=Number(rule.default||s.default_quantity||min||1),step=Number(rule.step||s.quantity_step||1),stock=Math.max(0,Number(rule.stock||0));
                var row=document.createElement('div');
                row.className='wbam-service-row';
                row.setAttribute('data-service-row',String(s.id));
                var left=document.createElement('label');
                left.className='wbam-service-row__name';
                var cb=document.createElement('input');
                cb.type='checkbox';
                cb.setAttribute('data-service-id',String(s.id));
                var title=document.createElement('span');
                title.className='wbam-service-row__label';
                var name=document.createElement('span');
                name.className='wbam-service-row__title';
                name.textContent=s.name;
                var price=document.createElement('small');
                price.className='wbam-service-row__price';
                price.textContent=money(s.base_price,'PHP')+' each';
                var subtotal=document.createElement('strong');
                subtotal.className='wbam-service-row__subtotal';
                subtotal.setAttribute('data-service-subtotal',String(s.id));
                subtotal.textContent=money(0,'PHP');
                subtotal.hidden=true;
                title.appendChild(name);
                title.appendChild(price);
                title.appendChild(subtotal);
                var availability=document.createElement('small');
                availability.className='wbam-service-row__availability';
                availability.setAttribute('data-service-availability',String(s.id));
                availability.setAttribute('data-configured-stock',String(stock));
                availability.textContent=stock>0?'Available: '+stock:'Available: Unlimited';
                title.appendChild(availability);
                left.appendChild(cb);
                left.appendChild(title);
                var qty=document.createElement('input');
                qty.type='number';
                qty.setAttribute('data-service-qty',String(s.id));
                qty.setAttribute('data-configured-max',String(max>0?max:0));
                qty.min=String(Math.max(1,min));
                qty.step=String(Math.max(1,step));
                if(max>0){
                    qty.max=String(max);
                }
                qty.value=String(Math.max(1,def));
                qty.disabled=true;
                cb.addEventListener('change',function(){
                    qty.disabled=!cb.checked;
                    refreshServiceInventory();
                    refreshPrice();
                }
                );
                qty.addEventListener('input',function(){
                    refreshPrice();
                }
                );
                qty.addEventListener('change',function(){
                    refreshServiceInventory();
                    refreshPrice();
                }
                );
                row.appendChild(left);
                row.appendChild(qty);
                box.appendChild(row);
            }
            );
        }
        function servicesPayload(){
            return qa('[data-service-id]:checked').map(function(cb){
                var id=Number(cb.getAttribute('data-service-id')),qty=q('[data-service-qty="'+id+'"]');
                return {
                    service_id:id,quantity:Math.max(1,Number(qty&&qty.value||1))
                }
                ;
            }
            );
        }
        function basePayload(){
            return {
                location_id:Number(field('location_id').value||0),item_id:Number(field('item_id').value||0),resource_id:Number(field('resource_id').value||0),option_key:field('option_key').value||'',duration:Number(field('duration').value||0),resource_quantity:Math.max(1,Number(field('resource_quantity').value||1))
            }
            ;
        }
        function slotPayload(){
            var p=basePayload();
            p.date=field('date').value||'';
            return p;
        }
        function bookingPayload(){
            var p=slotPayload();
            p.source='frontend';
            p.session_key=getSessionKey();
            p.start_time=field('start_time').value||'';
            p.services=servicesPayload();
            return p;
        }
        function getSessionKey(){
            var key='';
            try{
                key=sessionStorage.getItem('wbam_booking_session')||'';
            } catch(e){
            }
            if(!key){
                key=randomKey();
                try{
                    sessionStorage.setItem('wbam_booking_session',key);
                } catch(e){
                }
            }
            return key;
        }
        function validBooking(p){
            return p.item_id&&(coreMode||p.resource_id)&&p.date&&p.start_time&&p.duration>0;
        }
        function setBusy(button,busy,label){
            if(!button)return;
            button.disabled=busy;
            if(busy){
                button.dataset.originalText=button.textContent;
                button.textContent=label;
            } else if(button.dataset.originalText){
                button.textContent=button.dataset.originalText;
                delete button.dataset.originalText;
            }
        }
        function configurePickerVisibility(){
            dateCalendar.hidden=dateStyle!=='calendar';
            dateDropdown.hidden=dateStyle!=='dropdown';
            dateNative.hidden=dateStyle!=='native';
            timeGrid.hidden=timeStyle!=='grid';
            timeDropdown.hidden=timeStyle!=='dropdown';
        }
        function resetTimes(message){
            state.slots=[];
            field('start_time').value='';
            timeGrid.innerHTML='';
            resetSelect(timeDropdown,message||'Select an available duration first');
            timeDropdown.disabled=true;
            timeHelp.textContent=message||'Select an available duration to see complete time blocks.';
            var servicesWrap=q('[data-services-wrap]');
            if(servicesWrap)servicesWrap.hidden=true;
            resetServiceInventoryLabels();
        }
        function resetSchedule(){
            state.dates=[];
            state.calendarDays={
            }
            ;
            field('date').value='';
            state.calendarMonth=null;
            dateCalendar.innerHTML='';
            resetSelect(dateDropdown,'Select available date');
            dateDropdown.disabled=true;
            dateNative.value='';
            resetDurations();
            resetTimes();
            dateHelp.textContent='Choose a date first. WBAM will then load only durations that still have a complete available time block.';
        }
        function availableDateMap(){
            var map={
            }
            ;
            state.dates.forEach(function(d){
                map[d.value]=d;
            }
            );
            return map;
        }
        function selectDate(value){
            if(!value)return;
            var map=availableDateMap();
            if(!map[value]){
                field('date').value='';
                resetDurations();
                resetTimes('No available time block is available on that date.');
                showAlert('That date is not available. Please choose another date.','error');
                return;
            }
            field('date').value=value;
            dateDropdown.value=value;
            dateNative.value=value;
            showAlert('');
            renderCalendar();
            loadAvailableDurations();
        }
        function renderDateDropdown(){
            resetSelect(dateDropdown,'Select available date');
            state.dates.forEach(function(d){
                option(dateDropdown,d.value,d.label);
            }
            );
            dateDropdown.disabled=!state.dates.length;
            if(field('date').value){
                dateDropdown.value=field('date').value;
            }
        }
        function renderNativeBounds(){
            if(!state.dates.length){
                dateNative.disabled=true;
                return;
            }
            dateNative.disabled=false;
            dateNative.min=state.dates[0].value;
            dateNative.max=state.dates[state.dates.length-1].value;
            if(field('date').value){
                dateNative.value=field('date').value;
            }
        }
        function renderCalendar(){
            if(dateStyle!=='calendar')return;
            var map=availableDateMap(),selected=field('date').value||'',available=state.dates,visualMap=state.calendarDays||{
            }
            ;
            if(!available.length&&!Object.keys(visualMap).length){
                dateCalendar.innerHTML='<div class="wbam-calendar-empty">No available dates.</div>';
                return;
            }
            if(!state.calendarMonth){
                var seed=parseISO(selected||(available[0]&&available[0].value)||Object.keys(visualMap)[0]);
                state.calendarMonth=new Date(seed.getFullYear(),seed.getMonth(),1);
            }
            var y=state.calendarMonth.getFullYear(),m=state.calendarMonth.getMonth(),first=new Date(y,m,1),last=new Date(y,m+1,0),startOffset=(first.getDay()+6)%7;
            var html='<div class="wbam-calendar__nav"><button type="button" data-cal-prev aria-label="Previous month">‹</button><strong>'+new Intl.DateTimeFormat(undefined,{
                month:'long',year:'numeric'
            }
            ).format(first)+'</strong><button type="button" data-cal-next aria-label="Next month">›</button></div><div class="wbam-calendar__weekdays">';
            ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'].forEach(function(x){
                html+='<span>'+x+'</span>';
            }
            );
            html+='</div><div class="wbam-calendar__days">';
            for(var i=0;
            i<startOffset;
            i++){
                html+='<span class="wbam-calendar__blank"></span>';
            }
            for(var day=1;
            day<=last.getDate();
            day++){
                var ds=y+'-'+String(m+1).padStart(2,'0')+'-'+String(day).padStart(2,'0'),meta=map[ds]||null,visual=visualMap[ds]||{
                }
                ,ok=!!meta,hasBlock=!!visual.block_reason,cls='wbam-calendar__day'+(ok?' is-available':' is-unavailable')+(selected===ds?' is-selected':'')+(hasBlock?' has-blocked-period':'')+(visual.block_full_day?' is-blocked-full-day':'');
                var style='',title='';
                if(ok){
                    var occupied=Math.max(0,Math.min(100,Number(meta.occupied_pct||0)));
                    style='--wbam-day-occupied:'+occupied+'%;';
                    var free=Number(meta.slot_count||0);
                    title=free+' currently selectable start time'+(free===1?'':'s')+'; '+Math.round(occupied)+'% booked';
                }
                if(hasBlock){
                    var blockStart=Math.max(0,Math.min(100,Number(visual.block_start_pct||0))),blockEnd=Math.max(blockStart,Math.min(100,Number(visual.block_end_pct||100))),blockSize=visual.block_size_pct!=null?Math.max(0,Math.min(100,Number(visual.block_size_pct||0))):Math.max(0,blockEnd-blockStart);
                    style+='--wbam-block-start:'+blockStart+'%;--wbam-block-end:'+blockEnd+'%;--wbam-block-size:'+blockSize+'%;';
                    var blocked=String(visual.block_reason||'Blocked')+(visual.block_time?' · '+String(visual.block_time):'');
                    title=title?title+' · '+blocked:blocked;
                }
                var esc=function(v){
                    return String(v).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
                }
                ;
                var attrs=style?' style="'+style+'"':'';
                if(title){
                    attrs+=' data-tooltip="'+esc(title)+'" aria-label="'+esc(title)+'"';
                }
                var discountLabel=visual.discount_label?String(visual.discount_label):'';
                html+='<button type="button" class="'+cls+(discountLabel?' has-discount':'')+'" data-date="'+ds+'"'+attrs+' '+(ok?'':'disabled')+'><span>'+day+'</span>'+(discountLabel?'<em class="wbam-calendar__discount-badge">'+esc(discountLabel)+'</em>':'')+'</button>';
            }
            html+='</div>';
            dateCalendar.innerHTML=html;
            var prev=dateCalendar.querySelector('[data-cal-prev]'),next=dateCalendar.querySelector('[data-cal-next]');
            if(prev)prev.addEventListener('click',function(){
                state.calendarMonth=new Date(y,m-1,1);
                renderCalendar();
            }
            );
            if(next)next.addEventListener('click',function(){
                state.calendarMonth=new Date(y,m+1,1);
                renderCalendar();
            }
            );
            Array.prototype.forEach.call(dateCalendar.querySelectorAll('[data-date]:not([disabled])'),function(btn){
                btn.addEventListener('click',function(){
                    selectDate(btn.getAttribute('data-date'));
                }
                );
            }
            );
        }
        function loadAvailableDates(){
            var p=basePayload(),requestId=++state.dateRequest,item=findById(catalog.items,p.item_id);
            resetDurations();
            resetTimes();
            field('date').value='';
            if(!p.item_id||(!coreMode&&!p.resource_id)||!selectionReadyForSchedule()){
                resetSchedule();
                if(!coreMode&&p.item_id&&!p.resource_id){
                    dateHelp.textContent='No Resource is assigned to this Bookable Item at the selected Location.';
                    showAlert('No valid Resource is assigned to this Bookable Item for the selected Location.','error');
                } else if(!coreMode&&p.resource_id&&resourceNeedsOption()&&!field('option_key').value){
                    dateHelp.textContent='Select a Resource Option first. Available dates depend on the selected option.';
                    showAlert('','');
                }
                return Promise.resolve();
            }
            p.duration=Math.max(60,Number(item&&item.min_duration_minutes||60));
            dateHelp.textContent='Loading available dates…';
            dateDropdown.disabled=true;
            dateNative.disabled=true;
            dateCalendar.innerHTML='<div class="wbam-calendar-loading">Checking available dates…</div>';
            p.start_date=isoToday();
            p.days=Number(cfg.dateHorizon||90);
            return request('availability/dates','POST',p).then(function(res){
                if(requestId!==state.dateRequest)return;
                state.dates=res&&Array.isArray(res.dates)?res.dates:[];
                state.calendarDays={
                }
                ;
                if(res&&Array.isArray(res.calendar_days)){
                    res.calendar_days.forEach(function(d){
                        if(d&&d.value)state.calendarDays[d.value]=d;
                    }
                    );
                }
                state.calendarMonth=null;
                renderDateDropdown();
                renderNativeBounds();
                renderCalendar();
                if(!state.dates.length){
                    var reason=(res&&res.diagnostic&&res.diagnostic.primary_message)?String(res.diagnostic.primary_message):((res&&res.message)?String(res.message):'No available dates were found.');
                    if(res&&res.diagnostic&&res.diagnostic.catalog_source&&res.diagnostic.catalog_source.title&&reason.indexOf(res.diagnostic.catalog_source.title)===-1){
                        reason+=' Schedule source: '+String(res.diagnostic.catalog_source.title)+'.';
                    }
                    dateHelp.textContent=reason;
                    showAlert(reason,'error');
                } else{
                    dateHelp.textContent=state.dates.length+' bookable date'+(state.dates.length===1?'':'s')+' in the current booking window. Choose a date to load only durations that still fit.';
                    showAlert('');
                }
            }
            ).catch(function(err){
                if(requestId!==state.dateRequest)return;
                state.dates=[];
                renderCalendar();
                dateHelp.textContent='Unable to load available dates.';
                showAlert((err.data&&err.data.message)||err.message,'error');
            }
            );
        }
        function loadAvailableDurations(){
            var p=slotPayload(),requestId=++state.durationRequest,sel=field('duration');
            resetDurations('Loading available durations…');
            resetTimes();
            if(!p.item_id||!p.date||(!coreMode&&!p.resource_id))return Promise.resolve();
            return request('availability/durations','POST',p).then(function(res){
                if(requestId!==state.durationRequest)return;
                var durations=res&&Array.isArray(res.durations)?res.durations:[],fixed=!!(res&&res.fixed_duration);
                resetSelect(sel,'Select available duration');
                durations.forEach(function(d){
                    option(sel,d.value,d.label||durationText(d.value));
                }
                );
                sel.disabled=!durations.length;
                if(!durations.length){
                    if(durationHelp)durationHelp.textContent='No duration has a complete available time block on this date.';
                    showAlert('No complete booking duration remains on this date. Please choose another date.','error');
                    return;
                }
                showAlert('');
                if(fixed&&durations.length===1){
                    sel.value=String(durations[0].value);
                    sel.disabled=true;
                    if(durationHelp)durationHelp.textContent='Fixed duration: '+(durations[0].label||durationText(durations[0].value))+'.';
                    loadStartTimes();
                    return;
                }
                sel.disabled=false;
                if(durationHelp)durationHelp.textContent='Choose an available duration, then WBAM will load the available time blocks.';
                if(durations.length===1){
                    sel.value=String(durations[0].value);
                    loadStartTimes();
                }
            }
            ).catch(function(err){
                if(requestId!==state.durationRequest)return;
                resetDurations('No available duration');
                if(durationHelp)durationHelp.textContent='Available durations could not be loaded.';
                showAlert((err.data&&err.data.message)||err.message,'error');
            }
            );
        }
        function durationText(minutes){
            minutes=Number(minutes||0);
            if(minutes%60===0){
                var h=minutes/60;
                return h+' hour'+(h===1?'':'s');
            }
            return (minutes/60).toFixed(1)+' hours';
        }
        function resetServiceInventoryLabels(){
            qa('[data-service-availability]').forEach(function(el){
                var stock=Math.max(0,Number(el.getAttribute('data-configured-stock')||0));
                el.textContent=stock>0?'Available: '+stock:'Available: Unlimited';
                el.classList.remove('is-unavailable');
                el.classList.add('is-available');
            }
            );
            qa('[data-service-qty]').forEach(function(input){
                var configured=Number(input.getAttribute('data-configured-max')||0);
                if(configured>0){
                    input.max=String(configured);
                } else{
                    input.removeAttribute('max');
                }
            }
            );
        }
        function refreshServiceInventory(){
            var date=field('date').value||'',start=field('start_time').value||'',selected=servicesPayload();
            if(!date||!start){
                resetServiceInventoryLabels();
                return Promise.resolve();
            }
            if(!selected.length){
                return Promise.resolve();
            }
            var p=bookingPayload();
            return request('availability/check','POST',p).then(function(res){
                var inventory=res&&res.service_inventory&&Array.isArray(res.service_inventory.inventory)?res.service_inventory.inventory:[];
                inventory.forEach(function(line){
                    var id=Number(line.service_id||0),el=q('[data-service-availability="'+id+'"]'),qty=q('[data-service-qty="'+id+'"]');
                    if(!el)return;
                    if(line.remaining_quantity===null||typeof line.remaining_quantity==='undefined'){
                        el.textContent='Available: Unlimited';
                        el.classList.add('is-available');
                        el.classList.remove('is-unavailable');
                        return;
                    }
                    var remaining=Math.max(0,Number(line.remaining_quantity||0));
                    el.textContent='Available: '+remaining;
                    el.classList.toggle('is-unavailable',remaining<1);
                    el.classList.toggle('is-available',remaining>0);
                    if(qty){
                        var configured=Number(qty.getAttribute('data-configured-max')||0),effective=configured>0?Math.min(configured,remaining):remaining;
                        if(effective>0){
                            qty.max=String(effective);
                            if(Number(qty.value||1)>effective){
                                qty.value=String(effective);
                            }
                        } else{
                            qty.max='0';
                        }
                    }
                }
                );
                if(res&&res.available===false&&res.code==='service_inventory_conflict'){
                    showAlert(res.message||'One of the selected add-ons is no longer available for this time.','error');
                } else{
                    showAlert('');
                }
            }
            ).catch(function(err){
                showAlert((err.data&&err.data.message)||err.message,'error');
            }
            );
        }
        function selectTime(value){
            field('start_time').value=value||'';
            timeDropdown.value=value||'';
            Array.prototype.forEach.call(timeGrid.querySelectorAll('[data-time]'),function(btn){
                btn.classList.toggle('is-selected',btn.getAttribute('data-time')===value);
            }
            );
            renderServices();
            refreshServiceInventory();
            refreshPrice();
        }
        function renderTimeGrid(){
            timeGrid.innerHTML='';
            if(!state.slots.length){
                timeGrid.innerHTML='<div class="wbam-time-empty">No available time blocks.</div>';
                return;
            }
            var heading=document.createElement('div');
            heading.className='wbam-time-grid__date';
            heading.textContent=formatDate(field('date').value)+' · '+durationText(Number(field('duration').value||60));
            timeGrid.appendChild(heading);
            var list=document.createElement('div');
            list.className='wbam-time-grid__options';
            state.slots.forEach(function(s){
                var btn=document.createElement('button');
                btn.type='button';
                btn.className='wbam-time-option';
                btn.setAttribute('data-time',s.value);
                btn.textContent=s.range_label||s.label;
                btn.addEventListener('click',function(){
                    selectTime(s.value);
                }
                );
                list.appendChild(btn);
            }
            );
            timeGrid.appendChild(list);
        }
        function renderTimeDropdown(){
            resetSelect(timeDropdown,'Select available time');
            state.slots.forEach(function(s){
                option(timeDropdown,s.value,s.range_label||s.label);
            }
            );
            timeDropdown.disabled=!state.slots.length;
        }
        function loadStartTimes(){
            var p=slotPayload(),requestId=++state.slotRequest;
            resetTimes('Loading available time blocks…');
            if(!p.item_id||(!coreMode&&!p.resource_id)||!p.date||!p.duration)return Promise.resolve();
            return request('availability/slots','POST',p).then(function(res){
                if(requestId!==state.slotRequest)return;
                state.slots=res&&Array.isArray(res.slots)?res.slots:[];
                renderTimeGrid();
                renderTimeDropdown();
                if(!state.slots.length){
                    timeHelp.textContent='No complete '+durationText(p.duration)+' time block remains on this date.';
                    showAlert('No available time remains for the selected date and duration. Please choose another date.','error');
                } else{
                    timeHelp.textContent='Only time blocks that fit the complete '+durationText(p.duration)+' are shown.';
                    showAlert('');
                    if(state.slots.length===1){
                        selectTime(String(state.slots[0].value));
                    }
                }
            }
            ).catch(function(err){
                if(requestId!==state.slotRequest)return;
                resetTimes('Unable to load times');
                showAlert((err.data&&err.data.message)||err.message,'error');
            }
            );
        }
        function applySelection(){
            var quote=state.quote||localBasePrice()||{
            }
            ;
            ensurePhilippineAddress();
            q('[data-quote-base]').textContent=money(quote.base_total||0,quote.currency||'PHP');
            q('[data-quote-services]').textContent=money(quote.service_total||0,quote.currency||'PHP');
            q('[data-quote-total]').textContent=money(quote.grand_total!=null?quote.grand_total:quote.base_total||0,quote.currency||'PHP');
            step1.hidden=true;
            step2.hidden=false;
            step3.hidden=true;
            q('[data-action="submit"]').disabled=false;
            step2.scrollIntoView({
                behavior:'smooth',block:'start'
            }
            );
        }
        q('[data-action="hold"]').addEventListener('click',function(){
            var btn=this,p=bookingPayload();
            showAlert('');
            if(!validBooking(p)){
                showAlert((cfg.i18n&&cfg.i18n.selectRequired)||'Please select an available date and time first.','error');
                return;
            }
            setBusy(btn,true,(cfg.i18n&&cfg.i18n.loading)||'Checking availability…');
            refreshPrice().then(function(){
                applySelection();
            }
            ).catch(function(err){
                showAlert((err.data&&err.data.message)||err.message,'error');
            }
            ).finally(function(){
                setBusy(btn,false);
            }
            );
        }
        );
        q('[data-action="change"]').addEventListener('click',function(){
            step2.hidden=true;
            step1.hidden=false;
            showAlert('');
            step1.scrollIntoView({
                behavior:'smooth',block:'start'
            }
            );
        }
        );
        q('[data-action="submit"]').addEventListener('click',function(){
            var btn=this;
            if(state.submitting)return;
            var first=q('[data-customer="first_name"]').value.trim(),last=q('[data-customer="last_name"]').value.trim(),email=q('[data-customer="email"]').value.trim(),phone=q('[data-customer="phone"]').value.trim(),country=q('[data-customer="country"]').value.trim(),provinceEl=q('[data-customer="province"]'),cityEl=q('[data-customer="city"]'),barangayEl=q('[data-customer="barangay"]'),fieldText=function(el){
                if(!el)return'';
                if(el.tagName==='SELECT'){
                    var o=el.options[el.selectedIndex];
                    return o?o.text.trim():'';
                }
                return String(el.value||'').trim();
            }
            ,province=fieldText(provinceEl),city=fieldText(cityEl),barangay=fieldText(barangayEl),street=q('[data-customer="street"]').value.trim(),address2=q('[data-customer="address_2"]').value.trim(),terms=q('[data-agreement="terms"]').checked,privacy=q('[data-agreement="privacy"]').checked;
            if((!first&&!last)||!country||!province||!city||(cfg.philippineAddress&&!barangay)||!street||!phone||!email||email.indexOf('@')<1||!terms||!privacy){
                showAlert((cfg.i18n&&cfg.i18n.customerRequired)||'Please complete your customer details and agreements.','error');
                return;
            }
            var address=[address2,street,barangay,city,province,country].filter(Boolean).join(', '),schedule=bookingPayload();
            state.submitting=true;
            setBusy(btn,true,(cfg.i18n&&cfg.i18n.creating)||'Creating your booking…');
            var body=Object.assign({
            }
            ,schedule,{
                source:'frontend',customer:{
                    first_name:first,last_name:last,email:email,phone:phone,address:address,country:country,province:province,city:city,barangay:barangay,street:street,address_2:address2
                }
                ,notes:field('notes').value.trim(),agreements:{
                    terms:terms,privacy:privacy
                }
            }
            );
            request('bookings/frontend','POST',body).then(function(res){
                if(!res.success||!res.booking)throw new Error(res.message||'Unable to create booking.');
                var booking=res.booking,pricing=booking.pricing||{
                }
                ,quote=state.quote||{
                }
                ;
                q('[data-confirm-reference]').textContent=booking.reference||'—';
                var statusKey=booking.status||'booking_received';
                q('[data-confirm-status]').textContent=statusKey==='booking_received'?'Pending Payment':statusKey.replace(/_/g,' ').replace(/\b\w/g,function(m){
                    return m.toUpperCase();
                }
                );
                q('[data-confirm-total]').textContent=money(pricing.grand_total!=null?pricing.grand_total:quote.grand_total,pricing.currency||quote.currency||'PHP');
                var emailDispatch=dispatchBookingEmails(booking);
                if(cfg.thankYouRedirect){
                    return Promise.resolve(emailDispatch).then(function(){
                        window.location.assign(String(cfg.thankYouRedirect));
                    }
                    );
                }
                step1.hidden=true;
                step2.hidden=true;
                step3.hidden=false;
                if(formHeader)formHeader.hidden=true;
                showAlert('');
                step3.scrollIntoView({
                    behavior:'smooth',block:'start'
                }
                );
            }
            ).catch(function(err){
                var msg=(err.data&&err.data.message)||err.message||'Unable to create booking.';
                showAlert(msg,'error');
                if(err.data&&err.data.availability){
                    step2.hidden=true;
                    step1.hidden=false;
                    resetTimes();
                    loadAvailableDates();
                    step1.scrollIntoView({
                        behavior:'smooth',block:'start'
                    }
                    );
                }
            }
            ).finally(function(){
                state.submitting=false;
                setBusy(btn,false);
            }
            );
        }
        );
        field('location_id').addEventListener('change',function(){
            resetSelect(field('item_id'),'Select item');
            if(field('resource_id')&&field('resource_id').tagName==='SELECT'){
                resetSelect(field('resource_id'),'Select resource');
            } else if(field('resource_id')){
                field('resource_id').value='';
            }
            if(field('option_key')&&field('option_key').tagName==='SELECT'){
                resetSelect(field('option_key'),'Select option');
            } else if(field('option_key')){
                field('option_key').value='';
            }
            var optionField=q('[data-option-field]');
            if(optionField)optionField.hidden=true;
            resetDurations();
            resetSchedule();
            populateItems();
            refreshPrice();
        }
        );
        field('item_id').addEventListener('change',function(){
            if(field('resource_id')&&field('resource_id').tagName==='SELECT'){
                resetSelect(field('resource_id'),'Select resource');
            } else if(field('resource_id')){
                field('resource_id').value='';
            }
            if(field('option_key')&&field('option_key').tagName==='SELECT'){
                resetSelect(field('option_key'),'Select option');
            } else if(field('option_key')){
                field('option_key').value='';
            }
            var optionField=q('[data-option-field]');
            if(optionField)optionField.hidden=true;
            resetDurations();
            populateResources();
            refreshPrice();
        }
        );
        field('resource_id').addEventListener('change',function(){
            if(field('option_key')&&field('option_key').tagName==='SELECT'){
                resetSelect(field('option_key'),'Select option');
            } else if(field('option_key')){
                field('option_key').value='';
            }
            updateResource();
            resetSchedule();
            if(selectionReadyForSchedule()){
                loadAvailableDates();
            }
            refreshPrice();
        }
        );
        field('option_key').addEventListener('change',function(){
            resetSchedule();
            loadAvailableDates();
            refreshPrice();
        }
        );
        field('duration').addEventListener('change',function(){
            resetTimes();
            if(field('duration').value){
                loadStartTimes();
            }
            refreshPrice();
        }
        );
        field('resource_quantity').addEventListener('change',function(){
            resetSchedule();
            loadAvailableDates();
        }
        );
        dateDropdown.addEventListener('change',function(){
            selectDate(this.value);
        }
        );
        dateNative.addEventListener('change',function(){
            selectDate(this.value);
        }
        );
        timeDropdown.addEventListener('change',function(){
            selectTime(this.value);
        }
        );
        configurePickerVisibility();
        populateLocations();
        applySelectorVisibility();
        resetSchedule();
    }
    document.addEventListener('DOMContentLoaded',function(){
        initCalendarTooltips();
        Array.prototype.forEach.call(document.querySelectorAll('[data-wbam-booking-form]'),init);
    }
    );
}
)();
