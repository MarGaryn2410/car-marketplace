export default function modelPicker(initialMake, initialSelection, modelIdsByMake) {
    return {
        makeId: String(initialMake ?? ''),
        selected: initialSelection.map(String),
        modelIdsByMake,
        limit: 10,
        notice: '',

        get availableIds() {
            const ids = this.modelIdsByMake[this.makeId];
            return Array.isArray(ids) ? ids : [];
        },

        changeMake(value) {
            this.makeId = String(value);
            this.selected = [];
            this.notice = '';
        },

        toggle(value, checked) {
            const id = String(value);

            if (!checked) {
                this.selected = this.selected.filter(selectedId => selectedId !== id);
                this.notice = '';
                return;
            }

            if (!this.availableIds.includes(id) || this.selected.includes(id)) {
                return;
            }

            if (this.selected.length >= this.limit) {
                this.notice = 'Select up to 10 models.';
                return;
            }

            this.selected = [...this.selected, id].sort((first, second) => Number(first) - Number(second));
            this.notice = '';
        },

        selectAll() {
            if (this.availableIds.length > this.limit) {
                this.notice = 'This make has more than 10 models. Choose up to 10 individually.';
                return;
            }

            this.selected = [...this.availableIds].sort((first, second) => Number(first) - Number(second));
            this.notice = '';
        },

        clear() {
            this.selected = [];
            this.notice = '';
        },
    };
}
