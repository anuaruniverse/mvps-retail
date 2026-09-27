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
Alpine.start();
