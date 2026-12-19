<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div class="dt-jal" x-data="dtJalali({ state: $wire.$entangle(@js($getStatePath())) })" x-on:keydown.escape="open = false" x-on:click.outside="open = false">
        <div class="dt-row">
            <input type="text" inputmode="numeric" dir="ltr" maxlength="10" autocomplete="off"
                   placeholder="۱۴۰۵/۰۹/۲۷" x-model="text" x-on:input="typed()" x-on:blur="sync()"
                   id="{{ $getId() }}" @disabled($isDisabled())
                   style="text-align:right;padding:.5rem .75rem;border:1px solid rgba(128,128,128,.4);border-radius:.5rem;background:transparent;color:inherit;min-width:0">
            <button type="button" class="dt-cal-btn" x-on:click="toggle()" aria-label="باز کردن تقویم" @disabled($isDisabled())>📅</button>
        </div>
        <div class="dt-pop" x-show="open" x-cloak x-transition.opacity.duration.100ms>
            <div class="dt-nav">
                <button type="button" x-on:click="move(1)" aria-label="ماه بعد" style="padding:.3rem .7rem">›</button>
                <span x-text="months[vm - 1] + ' ' + fa(vy)"></span>
                <button type="button" x-on:click="move(-1)" aria-label="ماه قبل" style="padding:.3rem .7rem">‹</button>
            </div>
            <div class="dt-grid">
                <template x-for="w in wd" :key="w"><span class="dt-wd" x-text="w"></span></template>
                <template x-for="(d, i) in days()" :key="vy + '-' + vm + '-' + i">
                    <span>
                        <button type="button" x-show="d" x-text="d ? fa(d) : ''" x-on:click="pick(d)" style="width:100%"
                                :class="{ 'dt-sel': isSel(d), 'dt-today': isToday(d) }"></button>
                    </span>
                </template>
            </div>
            <div class="dt-foot">
                <button type="button" x-on:click="setToday()" style="padding:.3rem .6rem">امروز</button>
                <button type="button" x-on:click="clear()" style="padding:.3rem .6rem">پاک کردن</button>
            </div>
        </div>
    </div>
</x-dynamic-component>
