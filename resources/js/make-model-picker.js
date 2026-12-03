import modelPicker from './model-picker.js';

export default function makeModelPicker(options, initialMake = '', initialSelection = []) {
    const make = options.find(option => option.id === String(initialMake));
    const ids = make?.models.map(model => model.id) ?? [];
    const selected = [...new Set((Array.isArray(initialSelection) ? initialSelection : []).map(String))]
        .filter(id => ids.includes(id)).sort((a, b) => Number(a) - Number(b)).slice(0, 10);

    return {
        ...modelPicker(make?.id ?? '', selected, Object.fromEntries(options.map(option => [option.id, option.models.map(model => model.id)]))),
        options,
        committedMake: make?.id ?? '',
        committedModels: [...selected],
        open: false,
        step: make ? 'models' : 'makes',
        makeSearch: '',
        modelSearch: '',

        get currentMake() { return this.options.find(option => option.id === this.makeId); },
        get availableIds() { return this.currentMake?.models.map(model => model.id) ?? []; },
        get filteredMakes() {
            const query = this.makeSearch.trim().toLocaleLowerCase();
            return this.options.filter(option => option.name.toLocaleLowerCase().includes(query));
        },
        get popularMakes() {
            return [...this.filteredMakes].filter(option => option.count > 0)
                .sort((a, b) => b.count - a.count || a.name.localeCompare(b.name)).slice(0, 5);
        },
        get filteredModels() {
            const query = this.modelSearch.trim().toLocaleLowerCase();
            return (this.currentMake?.models ?? []).filter(model => model.name.toLocaleLowerCase().includes(query));
        },
        get allSelected() { return this.availableIds.length > 0 && this.availableIds.every(id => this.selected.includes(id)); },
        get summary() {
            const chosenMake = this.options.find(option => option.id === this.committedMake);
            if (!chosenMake) return 'Any make';
            const names = chosenMake.models.filter(model => this.committedModels.includes(model.id)).map(model => model.name);
            if (names.length === 0) return `${chosenMake.name} (all models)`;
            return `${chosenMake.name}: ${names.slice(0, 2).join(', ')}${names.length > 2 ? ' +' + (names.length - 2) : ''}`;
        },
        show() {
            this.makeId = this.committedMake;
            this.selected = [...this.committedModels];
            this.step = this.makeId ? 'models' : 'makes';
            this.makeSearch = this.modelSearch = this.notice = '';
            this.open = true;
            this.focusSearch();
        },
        focusSearch() {
            this.$nextTick(() => (this.step === 'makes' ? this.$refs.makeSearch : this.$refs.modelSearch).focus());
        },
        chooseMake(id) {
            if (this.makeId !== id) this.changeMake(id);
            this.modelSearch = '';
            this.step = 'models';
            this.focusSearch();
        },
        changeStep() { this.step = 'makes'; this.focusSearch(); },
        clearSelection() { this.changeMake(''); this.step = 'makes'; this.makeSearch = this.modelSearch = ''; this.focusSearch(); },
        toggleAll(checked) { checked ? this.selectAll() : this.clear(); },
        apply() {
            this.committedMake = this.makeId;
            this.committedModels = [...this.selected];
            this.close();
        },
        close() {
            if (!this.open) return;
            this.open = false;
            this.makeId = this.committedMake;
            this.selected = [...this.committedModels];
            this.$refs.trigger.focus();
        },
        trapFocus(event) {
            const controls = [...this.$refs.panel.querySelectorAll('button,input,a[href],[tabindex]')]
                .filter(element => !element.disabled && element.getClientRects().length);
            const first = controls[0], last = controls[controls.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        },
    };
}
