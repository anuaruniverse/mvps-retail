import Alpine from 'alpinejs';
window.Alpine = Alpine;
Alpine.data('inventoryDocumentForm', (initialItems, variants, lookupUrl, type) => ({
    variants, type, lookupUrl, barcode: '', message: '', busy: false, nextKey: 0, items: [],
    init() { this.items = initialItems.map(item => ({...item, key: this.nextKey++})); if (!this.items.length) this.add(); },
    add() { if (this.items.length < 100) this.items.push({key:this.nextKey++, product_variant_id:'', quantity:this.type === 'count' ? '0' : '1', purchase_price:''}); },
    remove(index) { this.items.splice(index, 1); if (!this.items.length) this.add(); },
    choose(item) { item.purchase_price = this.variants.find(v => String(v.id) === String(item.product_variant_id))?.purchase_price ?? ''; },
    async scan() {
        if (this.busy || !this.barcode.trim()) return;
        this.busy = true; this.message = '';
        try {
            const url = new URL(this.lookupUrl); url.searchParams.set('q', this.barcode.trim()); url.searchParams.set('type', this.type);
            const response = await fetch(url, {headers:{Accept:'application/json'}});
            if (!response.ok) throw new Error('Lookup failed');
            const {variant} = await response.json();
            if (!variant) { this.message = 'Код не найден. Добавьте вариант в каталог или проверьте статус товара.'; return; }
            if (!this.variants.some(v => v.id === variant.id)) this.variants.push(variant);
            let item = this.items.find(i => String(i.product_variant_id) === String(variant.id));
            if (item) item.quantity = Math.min(1000000, Number(item.quantity || 0) + 1);
            else {
                item = this.items.find(i => !i.product_variant_id);
                if (!item) { if (this.items.length >= 100) { this.message = 'Максимум 100 позиций.'; return; } this.add(); item = this.items[this.items.length-1]; }
                item.product_variant_id = String(variant.id); item.quantity = '1'; item.purchase_price = variant.purchase_price;
            }
            this.barcode = ''; this.message = 'Добавлено: ' + variant.label;
        } catch { this.message = 'Не удалось найти товар. Попробуйте снова.'; }
        finally { this.busy = false; }
    }
}));


Alpine.data('retailPos', (initialItems, variants, lookupUrl, customerUrl, location, customer) => ({
    variants, lookupUrl, customerUrl, location, customer, customers: [], customerSearch: '', search: '', barcode: '', message: '',
    items: [], nextKey: 0, busy: false, submitting: false, discount: '0', refreshVersion: 0,
    init() {
        this.items = initialItems.map(i => ({...i,key:this.nextKey++}));
        if (!this.items.length) this.add();
        this.discount = document.getElementById('discount').value;
        this.refresh(); this.findCustomer(); this.$nextTick(() => this.$refs.scan.focus());
    },
    add() { if (this.items.length < 100) this.items.push({key:this.nextKey++,product_variant_id:'',quantity:'1'}); },
    remove(index) { this.items.splice(index,1); if (!this.items.length) this.add(); },
    variant(item) { return this.variants.find(v => String(v.id) === String(item.product_variant_id)); },
    price(item) { return String(this.variant(item)?.unit_price ?? 0); },
    details(item) { const v = this.variant(item); return v ? this.format(BigInt(v.unit_price)) + (v.available === null ? '' : ' · Доступно: '+v.available) : ''; },
    money(value) { const m = String(value).trim().replace(',','.').match(/^(\d{1,9})(?:\.(\d{1,2}))?$/); return m ? BigInt(m[1])*100n+BigInt((m[2] || '').padEnd(2,'0')) : null; },
    format(amount) { const value = amount.toString(); const whole = (amount/100n).toString().replace(/\B(?=(\d{3})+(?!\d))/g,' '); return whole+','+(amount%100n).toString().padStart(2,'0')+' ₸'; },
    subtotal() { return this.items.reduce((sum,i)=>sum+BigInt(this.price(i))*BigInt(/^\d+$/.test(String(i.quantity)) ? i.quantity : 0),0n); },
    total() { const value = this.subtotal()-(this.money(this.discount) ?? 0n); return value < 0n ? 0n : value; },
    valid() { const d = this.money(this.discount); return d !== null && d <= this.subtotal() && this.items.length && this.items.every(i=>this.variant(i) && /^\d+$/.test(String(i.quantity)) && Number(i.quantity)>0 && Number(i.quantity)<=10000); },
    merge(options) { for (const v of options) { const index = this.variants.findIndex(i => i.id === v.id); if (index < 0) this.variants.push(v); else this.variants[index] = v; } },
    async request(exact, query) {
        const url = new URL(this.lookupUrl); url.searchParams.set('location',this.location); url.searchParams.set('q',query); url.searchParams.set('exact',exact ? '1' : '0');
        if (!exact) { for (const id of new Set(this.items.map(i=>i.product_variant_id).filter(Boolean))) url.searchParams.append('selected[]', id); }
        const response = await fetch(url,{headers:{Accept:'application/json'}}); if (!response.ok) throw new Error('lookup');
        return (await response.json()).variants;
    },
    async refresh() {
        const version = ++this.refreshVersion; this.busy = true;
        try {
            const options = await this.request(false,this.search);
            if (version !== this.refreshVersion) return;
            const chosen = new Set(this.items.map(i=>String(i.product_variant_id)));
            this.variants = this.variants.filter(v=>chosen.has(String(v.id))); this.merge(options);
            this.message = options.length ? 'Список товаров обновлён.' : 'Товары не найдены.';
        } catch { this.message = 'Не удалось обновить список товаров.'; }
        finally { if (version === this.refreshVersion) this.busy = false; }
    },
    async scan() {
        if (this.busy || !this.barcode.trim()) return; this.busy = true;
        try {
            const found = await this.request(true,this.barcode.trim());
            if (!found.length) { this.message = 'Код не найден среди активных товаров.'; return; }
            const v = found[0]; this.merge(found);
            let item = this.items.find(i=>String(i.product_variant_id) === String(v.id));
            if (item) item.quantity = Math.min(10000,Number(item.quantity || 0)+1);
            else { item = this.items.find(i=>!i.product_variant_id); if (!item) { if (this.items.length>=100) { this.message='Максимум 100 товаров.'; return; } this.add(); item = this.items[this.items.length-1]; } item.product_variant_id=String(v.id); item.quantity='1'; }
            this.barcode=''; this.message='Добавлено: '+v.label; this.$nextTick(()=>this.$refs.scan.focus());
        } catch { this.message='Не удалось найти товар. Попробуйте снова.'; }
        finally { this.busy=false; }
    },
    async findCustomer() {
        try { const url=new URL(this.customerUrl); url.searchParams.set('q',this.customerSearch); if (this.customer) url.searchParams.set('selected',this.customer); const response=await fetch(url,{headers:{Accept:'application/json'}}); if(!response.ok) throw new Error('customer'); this.customers=(await response.json()).customers; }
        catch { this.message='Не удалось загрузить покупателей.'; }
    }
}));
Alpine.data('shopVariants', (options) => ({
    options, size: '', color: '',
    init() { const first = options.find(v => v.available > 0) ?? options[0]; this.size = first?.size ?? ''; this.color = first?.color ?? ''; },
    get sizes() { return [...new Set(this.options.map(v => v.size))]; },
    get colors() { return [...new Set(this.options.filter(v => v.size === this.size).map(v => v.color))]; },
    get selected() { return this.options.find(v => v.size === this.size && v.color === this.color); },
    chooseSize() { if (!this.colors.includes(this.color)) this.color = this.colors[0] ?? ''; }
}));
Alpine.data('chartReadout', (points) => ({
    points, index: Math.max(0, points.length - 1),
    get point() { return this.points[this.index]; },
    inspect(event) {
        const bounds = event.currentTarget.getBoundingClientRect();
        const x = (event.clientX - bounds.left) / bounds.width * 960;
        this.index = Math.max(0, Math.min(this.points.length - 1, Math.round((x - 65) / 855 * (this.points.length - 1))));
    }
}));
Alpine.start();
