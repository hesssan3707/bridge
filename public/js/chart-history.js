(() => {
    const page = document.getElementById('history-page');
    if (!page || matchMedia('(max-width:800px)').matches) return;
    const byId = id => document.getElementById(id);
    const history = id => byId(`history-${id}`);
    const chartElement = byId('ttl-chart'), wrapper = byId('ttl-chart-wrap'), canvas = byId('ttl-drawing-layer');
    const context = canvas.getContext('2d'), status = byId('ttl-status'), market = byId('ttl-market');
    const timeframeBox = byId('ttl-timeframes'), timeframeSelect = byId('ttl-timeframe-select');
    const newsDialog = byId('ttl-panel-news'), newsRows = byId('ttl-news-rows');
    let noticeTimer = null;
    function notify(message) {
        clearTimeout(noticeTimer); status.textContent = message;
        if (message) noticeTimer = setTimeout(() => { status.textContent = ''; }, 4000);
    }
    if (!window.LightweightCharts) { notify('کتابخانه نمودار بارگذاری نشد.'); return; }
    const chart = LightweightCharts.createChart(chartElement, {
        layout:{background:{type:'solid', color:'#0f172a'}, textColor:'#cbd5e1', fontSize:12},
        grid:{vertLines:{color:'#1e293b'}, horzLines:{color:'#1e293b'}},
        crosshair:{mode:LightweightCharts.CrosshairMode.Normal, vertLine:{visible:false}, horzLine:{visible:false, labelVisible:false}},
        rightPriceScale:{borderColor:'#334155', scaleMargins:{top:0.1, bottom:0.1}},
        timeScale:{borderColor:'#334155', timeVisible:true, secondsVisible:false, barSpacing:6, rightOffset:8, shiftVisibleRangeOnNewBar:false},
        localization:{locale:'en-US'}
    });
    const series = chart.addCandlestickSeries({upColor:'#26a69a', downColor:'#ef5350', borderUpColor:'#26a69a', borderDownColor:'#ef5350', wickUpColor:'#26a69a', wickDownColor:'#ef5350', lastValueVisible:false});
    let snapshot = null, state = null, sessionId = null, timer = null, activeTool = null, anchor = null, selected = null, requestId = 0, loadingSnapshot = false;
    let timeframe = new URLSearchParams(location.search).get('timeframe') || localStorage.getItem('chart.timeframe') || '5m';
    const initialMarket = new URLSearchParams(location.search).get('symbol');
    if (initialMarket && Array.from(market.options).some(option => option.value === initialMarket)) market.value = initialMarket;
    const request = async (url, options = {}) => {
        const response = await fetch(url, {...options, headers:{Accept:'application/json', 'Content-Type':'application/json', 'X-CSRF-TOKEN':page.dataset.csrf}});
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || 'عملیات با خطا روبه‌رو شد.');
        return result;
    };
    const action = handler => async event => { try { await handler(event); } catch (error) { notify(error.message); } };
    const sessionUrl = id => `${page.dataset.sessionUrl}/${id}`;
    function setPlaying(playing) {
        const button = history('play');
        button.innerHTML = playing
            ? '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4h4v16H6zm8 0h4v16h-4z"/></svg>'
            : '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4v16l13-8z"/></svg>';
        button.title = playing ? 'توقف' : 'پخش'; button.setAttribute('aria-label', button.title);
    }
    function stop() { clearInterval(timer); timer = null; setPlaying(false); }
    function updateReplayControls() {
        history('rewind').value = snapshot?.candles.length && state ? snapshot.candles.length - 1 - state.position : 0;
        history('speed').textContent = `${state?.speed || 1} CPS`;
    }
    function setTool(type) {
        activeTool = activeTool === type ? null : type; anchor = null; selected = null;
        [['ttl-draw-line','trendline'], ['ttl-draw-dashed-line','dashed_line'], ['ttl-draw-zone','trade_zone']].forEach(([id, name]) => {
            byId(id).classList.toggle('active', activeTool === name); byId(id).setAttribute('aria-pressed', String(activeTool === name));
        });
        draw();
    }
    function coordinate(point) {
        return {x:chart.timeScale().timeToCoordinate(point.time), y:series.priceToCoordinate(point.price)};
    }
    function draw() {
        context.clearRect(0, 0, canvas.clientWidth, canvas.clientHeight);
        const list = byId('ttl-lines-list'); list.replaceChildren();
        if (!state) return;
        state.shapes.forEach((shape, index) => {
            const start = coordinate(shape.start), end = coordinate(shape.end);
            if ([start.x, start.y, end.x, end.y].some(value => value === null)) return;
            context.strokeStyle = index === selected ? '#fbbf24' : '#60a5fa'; context.lineWidth = 2;
            context.setLineDash(shape.type === 'dashed_line' ? [5, 4] : []); context.beginPath();
            if (shape.type === 'trade_zone') { context.fillStyle = 'rgba(96,165,250,.1)'; context.fillRect(start.x, start.y, end.x-start.x, end.y-start.y); context.rect(start.x, start.y, end.x-start.x, end.y-start.y); }
            else { context.moveTo(start.x, start.y); context.lineTo(end.x, end.y); }
            context.stroke();
            if (selected === index) [start, end].forEach(point => { context.beginPath(); context.arc(point.x, point.y, 5, 0, Math.PI * 2); context.fillStyle = '#fbbf24'; context.fill(); });
            const item = document.createElement('div'); item.className = 'ttl-line-item';
            const select = document.createElement('button'); select.className = 'ttl-line-select'; select.textContent = `${index + 1} · ${{trendline:'ترندلاین', dashed_line:'خط‌چین', trade_zone:'محدوده معامله'}[shape.type]}`;
            select.addEventListener('click', () => { selected = index; draw(); });
            const remove = document.createElement('button'); remove.className = 'ttl-line-remove'; remove.textContent = '×'; remove.title = 'حذف شکل';
            remove.addEventListener('click', () => { state.shapes.splice(index, 1); selected = null; draw(); });
            item.append(select, remove); list.appendChild(item);
        });
        context.setLineDash([]);
    }
    function resize() {
        const rect = chartElement.getBoundingClientRect(), ratio = devicePixelRatio || 1;
        if (!rect.width || !rect.height) return;
        chart.resize(rect.width, rect.height); canvas.width = Math.round(rect.width * ratio); canvas.height = Math.round(rect.height * ratio);
        context.setTransform(ratio, 0, 0, ratio, 0, 0); draw();
    }
    function render(restore = false, follow = false) {
        if (!snapshot || !state || !snapshot.candles.length) { series.setData([]); byId('ttl-empty').hidden = false; draw(); return; }
        const range = restore ? state.range : chart.timeScale().getVisibleLogicalRange();
        const timeline = window.candleTimeline(snapshot.candles.slice(0, state.position + 1), timeframe);
        series.setData(timeline);
        byId('ttl-empty').hidden = true;
        if (follow) chart.timeScale().scrollToRealTime();
        else if (range && range.from < range.to) chart.timeScale().setVisibleLogicalRange(range);
        else chart.timeScale().scrollToRealTime();
        updateReplayControls();
        draw();
        return timeline.length;
    }
    function timeframes(items) {
        timeframeBox.replaceChildren(); timeframeSelect.replaceChildren();
        items.forEach(frame => {
            const button = document.createElement('button'); button.type = 'button'; button.textContent = frame; button.classList.toggle('active', frame === timeframe);
            button.addEventListener('click', () => { if (frame !== timeframe) { timeframe = frame; loadSnapshot(); } }); timeframeBox.appendChild(button);
            timeframeSelect.add(new Option(frame, frame, false, frame === timeframe));
        });
    }
    async function loadSnapshot() {
        const id = ++requestId; stop(); sessionId = null; selected = null; activeTool = null; anchor = null;
        loadingSnapshot = true; history('rewind').disabled = true;
        notify('در حال دریافت تاریخچه کندل‌ها…');
        try {
            const preview = await request(`${page.dataset.previewUrl}?${new URLSearchParams({symbol:market.value, timeframe})}`);
            if (id !== requestId) return;
            const first = preview.data;
            snapshot = {...first, news:[], symbol:market.value}; timeframe = first.timeframe || timeframe;
            state = {position:Math.max(0, first.candles.length - 1), speed:1, shapes:[]};
            timeframes(first.timeframes || []); history('sessions').value = ''; render(false, true);
            if (!first.candles.length) { notify('برای این بازار کندلی ذخیره نشده است.'); return; }
            const cutoff = first.candles[first.candles.length - 1].time;
            const data = await request(`${page.dataset.dataUrl}?${new URLSearchParams({symbol:market.value, timeframe})}`);
            if (id !== requestId) return;
            const currentTime = snapshot.candles[state.position]?.time;
            const previousFirst = snapshot.candles[0]?.time;
            snapshot = {...data, candles:data.candles.filter(candle => candle.time <= cutoff), symbol:market.value};
            const position = snapshot.candles.findIndex(candle => candle.time === currentTime);
            state.position = position >= 0 ? position : snapshot.candles.length - 1;
            const added = snapshot.candles.findIndex(candle => candle.time === previousFirst);
            const range = chart.timeScale().getVisibleLogicalRange();
            if (range && added > 0) state.range = {from:range.from + added, to:range.to + added};
            timeframes(data.timeframes || []); render(true); notify('');
        } catch (error) { if (id === requestId) notify(error.message); }
        finally { if (id === requestId) { loadingSnapshot = false; history('rewind').disabled = false; } }
    }
    async function listSessions() {
        const sessions = await request(page.dataset.sessionsUrl); history('sessions').replaceChildren(new Option('انتخاب سشن', ''));
        sessions.forEach(item => history('sessions').add(new Option(`${item.name} — ${item.symbol} ${item.timeframe}`, item.id)));
        history('sessions').value = sessionId || '';
    }
    async function openSession(id) {
        ++requestId; loadingSnapshot = false; history('rewind').disabled = false; stop(); const data = await request(sessionUrl(id)); sessionId = data.id; snapshot = data; state = data.state; timeframe = data.timeframe;
        market.value = data.symbol; timeframes([timeframe]); selected = null; render(true); history('sessions').value = String(id); notify('');
        const options = await request(`${page.dataset.previewUrl}?${new URLSearchParams({symbol:data.symbol, timeframe})}`);
        if (sessionId === data.id) timeframes(options.data.timeframes || [timeframe]);
    }
    async function save() {
        if (loadingSnapshot) throw new Error('لطفاً تا پایان بارگذاری تاریخچه صبر کنید.');
        if (!snapshot?.candles.length) throw new Error('کندلی برای ذخیره وجود ندارد.');
        state.range = chart.timeScale().getVisibleLogicalRange();
        if (!sessionId) {
            const name = prompt('نام سشن را وارد کنید:'); if (!name || !name.trim()) return;
            notify('در حال ذخیره سشن…');
            const result = await request(page.dataset.storeUrl, {method:'POST', body:JSON.stringify({name:name.trim(), symbol:market.value, timeframe, snapshot:{exchange:snapshot.exchange, candles:snapshot.candles, news:snapshot.news}})});
            sessionId = result.id;
        }
        await request(sessionUrl(sessionId), {method:'PUT', body:JSON.stringify({state})});
        await listSessions(); notify('سشن ذخیره شد.');
    }
    function move(offset) {
        if (!snapshot?.candles.length) return;
        state.position = Math.max(0, Math.min(snapshot.candles.length - 1, state.position + offset)); render();
        if (state.position === snapshot.candles.length - 1 && timer) { stop(); notify('به انتهای داده‌های سشن رسیدید.'); }
    }
    history('back').addEventListener('click', () => { stop(); move(-1); });
    history('next').addEventListener('click', () => { stop(); move(1); });
    history('rewind').addEventListener('focus', stop);
    history('rewind').addEventListener('beforeinput', event => {
        if (event.data && !/^[0-9]+$/.test(event.data)) event.preventDefault();
    });
    history('rewind').addEventListener('paste', event => {
        if (!/^[0-9]+$/.test(event.clipboardData.getData('text'))) event.preventDefault();
    });
    history('rewind').addEventListener('blur', () => {
        if (!snapshot?.candles.length || loadingSnapshot) return;
        stop();
        const hidden = Math.max(0, Number.parseInt(history('rewind').value, 10) || 0);
        state.position = Math.max(0, snapshot.candles.length - 1 - hidden);
        const length = render();
        const range = chart.timeScale().getVisibleLogicalRange();
        if (range && range.from < range.to && length) {
            const width = range.to - range.from, last = length - 1;
            chart.timeScale().setVisibleLogicalRange({from:last - width * 0.8, to:last + width * 0.2});
        }
    });
    history('play').addEventListener('click', () => {
        if (!snapshot?.candles.length) return;
        if (timer) return stop();
        if (state.position >= snapshot.candles.length - 1) { notify('ابتدا به عقب برگردید.'); return; }
        setPlaying(true); timer = setInterval(() => move(1), 1000 / state.speed);
    });
    function changeSpeed(delta) { if (!state) return; state.speed = Math.min(4, Math.max(1, state.speed + delta)); if (timer) { stop(); history('play').click(); } history('speed').textContent = `${state.speed} CPS`; }
    history('slower').addEventListener('click', () => changeSpeed(-1)); history('faster').addEventListener('click', () => changeSpeed(1));
    [['ttl-draw-line','trendline'], ['ttl-draw-dashed-line','dashed_line'], ['ttl-draw-zone','trade_zone']].forEach(([id, type]) => byId(id).addEventListener('click', () => setTool(type)));
    let chartPointer = null;
    chart.subscribeClick(param => {
        if (chartPointer?.moved) { chartPointer = null; return; }
        chartPointer = null;
        if (!state || !param.point || typeof param.time !== 'number') return;
        const price = series.coordinateToPrice(param.point.y); if (price === null) return;
        if (activeTool) {
            const point = {time:param.time, price};
            if (!anchor) { anchor = point; notify('نقطه دوم را انتخاب کنید.'); return; }
            state.shapes.push({type:activeTool, start:anchor, end:point}); anchor = null; notify(''); draw(); return;
        }
        selected = hitShape(param.point); draw();
    });
    function hitShape(point) {
        if (!state) return null;
        for (let index = state.shapes.length - 1; index >= 0; index--) {
            const shape = state.shapes[index], start = coordinate(shape.start), end = coordinate(shape.end);
            if ([start.x,start.y,end.x,end.y].some(value => value === null)) continue;
            if (shape.type === 'trade_zone' && point.x >= Math.min(start.x,end.x) && point.x <= Math.max(start.x,end.x) && point.y >= Math.min(start.y,end.y) && point.y <= Math.max(start.y,end.y)) return index;
            const dx = end.x-start.x, dy = end.y-start.y, length = dx*dx+dy*dy;
            const ratio = length ? Math.max(0, Math.min(1, ((point.x-start.x)*dx+(point.y-start.y)*dy)/length)) : 0;
            if (Math.hypot(point.x-start.x-ratio*dx, point.y-start.y-ratio*dy) < 8) return index;
        }
        return null;
    }
    let draggedPoint = null;
    wrapper.addEventListener('pointerdown', event => {
        if (event.button === 0) chartPointer = {id:event.pointerId, x:event.clientX, y:event.clientY, moved:false};
        if (event.button !== 0 || selected === null || activeTool || !state?.shapes[selected]) return;
        const rect = chartElement.getBoundingClientRect(), point = {x:event.clientX-rect.left, y:event.clientY-rect.top};
        const shape = state.shapes[selected];
        for (const key of ['start', 'end']) {
            const handle = coordinate(shape[key]);
            if (handle.x !== null && handle.y !== null && Math.hypot(point.x-handle.x, point.y-handle.y) < 10) {
                draggedPoint = key; wrapper.setPointerCapture(event.pointerId); chart.applyOptions({handleScroll:false}); event.preventDefault(); event.stopPropagation(); break;
            }
        }
    }, true);
    wrapper.addEventListener('pointermove', event => {
        if (chartPointer && chartPointer.id === event.pointerId && Math.hypot(event.clientX - chartPointer.x, event.clientY - chartPointer.y) >= 6) chartPointer.moved = true;
        if (!draggedPoint || selected === null) return;
        const rect = chartElement.getBoundingClientRect(), time = chart.timeScale().coordinateToTime(event.clientX-rect.left), price = series.coordinateToPrice(event.clientY-rect.top);
        if (typeof time === 'number' && price !== null) { state.shapes[selected][draggedPoint] = {time, price}; draw(); }
        event.preventDefault(); event.stopPropagation();
    }, true);
    const crosshairX = byId('ttl-crosshair-x'), crosshairY = byId('ttl-crosshair-y');
    wrapper.addEventListener('pointermove', event => {
        if (event.pointerType === 'touch') return;
        const rect = wrapper.getBoundingClientRect();
        const x = event.clientX - rect.left, y = event.clientY - rect.top;
        const visible = x >= 0 && x < chart.timeScale().width() && y >= 0 && y < chartElement.clientHeight - chart.timeScale().height();
        crosshairY.hidden = !visible;
        crosshairX.hidden = true;
        if (!visible) return;
        crosshairY.style.top = `${y}px`;
        const time = chart.timeScale().coordinateToTime(x);
        const index = snapshot?.candles.findIndex(candle => candle.time === time) ?? -1;
        const candleX = index >= 0 && index <= state.position ? chart.timeScale().timeToCoordinate(time) : null;
        if (Number.isFinite(candleX) && Math.abs(candleX - x) <= chart.timeScale().options().barSpacing / 2) {
            crosshairX.hidden = false;
            crosshairX.style.left = `${candleX}px`;
        }
    });
    wrapper.addEventListener('pointerleave', () => { crosshairX.hidden = true; crosshairY.hidden = true; });
    function finishDrag() { if (draggedPoint) { draggedPoint = null; chart.applyOptions({handleScroll:true}); } }
    wrapper.addEventListener('pointerup', finishDrag, true); wrapper.addEventListener('pointercancel', finishDrag, true);
    wrapper.addEventListener('contextmenu', event => {
        event.preventDefault(); const rect = chartElement.getBoundingClientRect();
        if (hitShape({x:event.clientX-rect.left, y:event.clientY-rect.top}) !== null) return;
        const menu = history('menu'), bounds = wrapper.getBoundingClientRect(); menu.hidden = false;
        menu.style.left = `${Math.max(0, Math.min(event.clientX-bounds.left, bounds.width-menu.offsetWidth))}px`;
        menu.style.top = `${Math.max(0, Math.min(event.clientY-bounds.top, bounds.height-menu.offsetHeight))}px`;
    });
    document.addEventListener('click', event => { if (!history('menu').contains(event.target)) history('menu').hidden = true; });
    history('new').addEventListener('click', () => { history('menu').hidden = true; loadSnapshot(); });
    history('save').addEventListener('click', action(async () => { history('menu').hidden = true; await save(); }));
    history('delete').addEventListener('click', action(async () => {
        if (!sessionId || !confirm('این سشن حذف شود؟')) return;
        await request(sessionUrl(sessionId), {method:'DELETE'}); sessionId = null; history('menu').hidden = true; await listSessions(); notify('سشن حذف شد.');
    }));
    history('sessions').addEventListener('change', action(async event => { if (event.target.value) { await openSession(event.target.value); history('menu').hidden = true; } }));
    market.addEventListener('change', loadSnapshot); timeframeSelect.addEventListener('change', () => { timeframe = timeframeSelect.value; loadSnapshot(); });
    byId('ttl-tab-news').addEventListener('click', () => {
        newsRows.replaceChildren();
        const current = snapshot?.candles[state?.position]?.time || 0;
        const events = (snapshot?.news || []).filter(item => Date.parse(`${item.event_at.replace(' ', 'T')}Z`) / 1000 <= current).slice(-100).reverse();
        if (!events.length) { const cell = newsRows.insertRow().insertCell(); cell.colSpan = 5; cell.textContent = 'خبری برای این بازه ذخیره نشده است.'; }
        events.forEach(item => { const row = newsRows.insertRow(); [new Date(`${item.event_at.replace(' ', 'T')}Z`).toLocaleString('fa-IR', {timeZone:'Asia/Tehran'}), item.event, item.impact, item.estimate || '—', item.previous || '—'].forEach((value, index) => { const cell = row.insertCell(); cell.textContent = value; if (index === 0 || index >= 3) cell.setAttribute('dir', 'ltr'); }); });
        newsDialog.showModal();
    });
    byId('ttl-news-close').addEventListener('click', () => newsDialog.close());
    chart.timeScale().subscribeVisibleLogicalRangeChange(draw); new ResizeObserver(resize).observe(chartElement);
    listSessions().catch(error => { notify(error.message); }); loadSnapshot();
})();
