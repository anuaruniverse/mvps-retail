@php($kind = str_contains(mb_strtolower($product->name),'джинс') || str_contains(mb_strtolower($product->name),'брюк') ? 'pants' : (str_contains(mb_strtolower($product->name),'куртк') || str_contains(mb_strtolower($product->name),'кардиган') ? 'jacket' : 'top'))
<span class="art-index">ESSENTIALS / {{ str_pad((string)$product->id,2,'0',STR_PAD_LEFT) }}</span>
<svg class="garment-illustration" viewBox="0 0 160 190" fill="none" stroke="currentColor" aria-hidden="true">
@if($kind==='pants')<path d="M43 22h74l5 60-13 87H84l-4-69-4 69H51L38 82z" fill="currentColor" fill-opacity=".12"/><path d="M43 34h74 M80 35v58 M45 43c16 0 15 14 0 18 M115 43c-16 0-15 14 0 18 M50 157h25 M85 157h25 M49 22v12 M111 22v12 M77 22v12"/>
@elseif($kind==='jacket')<path d="m57 31-24 17-17 98 21 4 17-65-4 77h61l-5-77 17 65 21-4-17-98-24-17-23 7z" fill="currentColor" fill-opacity=".12"/><path d="m57 31 9 22 14-15 14 15 9-22 M80 40v121 M57 112h15v20H55 M87 112h16l2 20H87 M23 133l18 5 M118 138l19-5"/>
@else<path d="m56 37-28 16-17 38 25 13 16-24v81h56V80l16 24 25-13-17-38-28-16c-3 21-45 21-48 0Z" fill="currentColor" fill-opacity=".12"/><path d="M56 37c1 29 48 29 48 0 M52 151h56 M15 82l25 12 M120 94l25-12 M52 79l-2-27 M108 79l2-27"/>
@endif
</svg><span class="art-caption">Фото скоро появится</span>
