(() => {
    const drawer = document.getElementById('studentNotificationDrawer');
    const bell = document.getElementById('studentNotificationBell');
    if (!drawer || !bell) return;
    const rolePrefix = '/' + (['admin','instructor','student'].includes(drawer.dataset.role) ? drawer.dataset.role : 'student');
    const count = document.getElementById('studentNotificationCount');
    const list = document.getElementById('studentNotificationList');
    const connection = document.getElementById('studentNotificationConnection');
    const pushStatus = document.getElementById('studentPushStatus');
    const pushButton = document.getElementById('enableStudentPush');
    const allRead = document.getElementById('readStudentNotifications');
    const more = document.getElementById('moreStudentNotifications');
    const pageSize = document.getElementById('studentNotificationPageSize');
    let reconciled = false;
    let items = [], latest = null, nextPage = null, key = null, loading = false, stopped = false, oldOverflow = '', pushBusy = false;
    async function request(url, method = 'GET', body) {
        const response = await fetch(url, { method, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': drawer.dataset.token }, ...(body ? {body:JSON.stringify(body)} : {}) });
        if ([401,403,419].includes(response.status) || response.redirected) { stopped = true; throw new Error('Sign in again to refresh notifications.'); }
        if (!response.ok) throw new Error('Unable to update notifications. Please try again.');
        return response.json();
    }
    function render() {
        list.replaceChildren();
        if (!items.length) { const empty=document.createElement('p');empty.textContent='No notifications yet.';empty.style.padding='20px';list.append(empty); }
        for (const item of items) {
            const article=document.createElement('article');article.dataset.unread=String(!item.read_at);
            const link=document.createElement('a');link.className='notification-card-link';
            const target = new URL(item.url, location.origin);
            link.href=target.origin===location.origin && target.pathname.startsWith(rolePrefix + '/') ? target.href : rolePrefix + '/dashboard';
            link.addEventListener('click',async event=>{if(event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;event.preventDefault();try{if(!item.read_at)await request(drawer.dataset.read,'POST',{id:item.id});}catch(error){connection.textContent=error.message;}finally{location.assign(link.href);}});
            const body=document.createElement('p');body.textContent=item.body;
            const time=document.createElement('time');time.dateTime=item.created_at;time.textContent=new Date(item.created_at).toLocaleString();
            const title=document.createElement('strong');title.textContent=item.title;
            const arrow=document.createElement('span');arrow.className='notification-arrow';arrow.setAttribute('aria-hidden','true');arrow.textContent='›';
            link.replaceChildren(title,body,time,arrow);
            article.append(link);
            if(!item.read_at){const read=document.createElement('button');read.type='button';read.className='btn btn-secondary';read.textContent='Mark Read';read.addEventListener('click',()=>markRead(item.id).catch(error=>connection.textContent=error.message));article.append(read);}
            list.append(article);
        }
        more.hidden=!nextPage;
    }
    async function refresh(append = false) {
        if (loading || stopped || !navigator.onLine || document.getElementById('consentModalOverlay')) return;
        loading=true;
        try {
            const url = new URL(drawer.dataset.feed, location.origin);
            const size = pageSize.value;
            url.searchParams.set('per_page', size);
            if (append && nextPage) url.searchParams.set('page', nextPage);
            const result = await request(url);
            if (size !== pageSize.value) {
                loading = false;
                return refresh();
            }
            const seen=new Set(items.map(item=>item.id));
            items=append ? [...items,...result.items.filter(item=>!seen.has(item.id))] : result.items;
            latest=result.latest_id;nextPage=result.next_page;key=result.push_key;
            count.textContent=result.unread>99?'99+':String(result.unread);count.hidden=result.unread===0;
            bell.setAttribute('aria-label',`Notifications, ${result.unread} unread`);allRead.disabled=!result.unread;
            if (!reconciled && key) { reconciled = true; reconcilePush().catch(()=>{}); }
            connection.textContent='Up to date. Refreshes every 15 seconds.';render();
        } catch(error){connection.textContent=error.message;} finally{loading=false;}
    }
    async function markRead(id) { await request(drawer.dataset.read,'POST',{id}); await refresh(); }
    bell.addEventListener('click',()=>{
        if(drawer.open)return;oldOverflow=document.body.style.overflow;drawer.showModal();document.body.style.overflow='hidden';bell.setAttribute('aria-expanded','true');document.getElementById('closeStudentNotifications').focus();refresh();
    });
    drawer.addEventListener('close',()=>{document.body.style.overflow=oldOverflow;bell.setAttribute('aria-expanded','false');bell.focus();});

    function isBackdrop(event) {
        if (event.target !== drawer) return false;
        const bounds = drawer.getBoundingClientRect();
        return event.clientX < bounds.left || event.clientX >= bounds.right
            || event.clientY < bounds.top || event.clientY >= bounds.bottom;
    }
    let pressedBackdrop = false;
    drawer.addEventListener('pointerdown', event => { pressedBackdrop = isBackdrop(event); });
    drawer.addEventListener('click', event => {
        if (pressedBackdrop && isBackdrop(event)) drawer.close();
        pressedBackdrop = false;
    });
    document.getElementById('closeStudentNotifications').addEventListener('click',()=>drawer.close());
    allRead.addEventListener('click',async()=>{if(!latest)return;allRead.disabled=true;try{await request(drawer.dataset.read,'POST',{through_id:latest});await refresh();}catch(error){connection.textContent=error.message;allRead.disabled=false;}});
    pageSize.addEventListener('change', () => refresh());
    more.addEventListener('click',()=>refresh(true));
    function supportsPush(){return window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;}
    async function registration(){return navigator.serviceWorker.register('/student-notifications-sw.js',{scope:'/'});}
    function bytes(value){const decoded=atob(value.replace(/-/g,'+').replace(/_/g,'/')+'='.repeat((4-value.length%4)%4));return Uint8Array.from(decoded,char=>char.charCodeAt(0));}
    async function reconcilePush(){
        if(!supportsPush()) return;
        const reg=await navigator.serviceWorker.getRegistration('/');
        const subscription=await reg?.pushManager.getSubscription();
        if(subscription) await request(drawer.dataset.push,'POST',subscription.toJSON());
    }
    async function pushState(){
        if(!supportsPush()){pushStatus.textContent='Phone alerts require a supported browser over HTTPS. On iPhone, add VeriFaceX to the Home Screen first.';return;}
        const reg=await navigator.serviceWorker.getRegistration('/');const sub=await reg?.pushManager.getSubscription();
        pushButton.textContent=sub?'Disable phone alerts':'Enable phone alerts';
    }
    pushButton.addEventListener('click',async()=>{
        if(pushBusy)return;
        if(!supportsPush()){await pushState();return;}
        pushBusy=true;pushButton.disabled=true;
        try{
            const existingReg = await navigator.serviceWorker.getRegistration('/');
            const existingSub = await existingReg?.pushManager.getSubscription();
            if (!key && !existingSub) { pushStatus.textContent='Phone alerts are not configured on this server yet. In-app notifications still work.'; return; }
            if(Notification.permission === 'default') {
                const permission = await Notification.requestPermission();
                if(permission !== 'granted') throw new Error('Notifications were not allowed. You can enable them in browser settings.');
            }
            const reg=await registration();await navigator.serviceWorker.ready;
            let subscription=await reg.pushManager.getSubscription();
            if(subscription){await request(drawer.dataset.push,'DELETE',{endpoint:subscription.endpoint});await subscription.unsubscribe();pushStatus.textContent='Phone alerts disabled on this device.';}
            else{
                const permission=await Notification.requestPermission();
                if(permission!=='granted')throw new Error('Notifications were not allowed. You can enable them in your browser settings.');
                subscription=await reg.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:bytes(key)});
                try{await request(drawer.dataset.push,'POST',subscription.toJSON());}catch(error){await subscription.unsubscribe();throw error;}
                pushStatus.textContent='Phone alerts enabled. You can disable them here at any time.';
            }
            await pushState();
        }catch(error){pushStatus.textContent=error.message;}finally{pushBusy=false;pushButton.disabled=false;}
    });
    window.addEventListener('online',()=>{stopped=false;refresh();});
    window.addEventListener('offline',()=>{connection.textContent='Offline. Saved notifications will refresh when you reconnect.';});
    document.addEventListener('visibilitychange',()=>{if(!document.hidden)refresh();});
    navigator.serviceWorker?.addEventListener('message',event=>{if(event.data?.type==='student-notification')refresh();});
    setInterval(()=>{if(!document.hidden)refresh();},15000);
    refresh();pushState().catch(()=>{});
    if(new URLSearchParams(location.search).has('notifications'))bell.click();
})();
