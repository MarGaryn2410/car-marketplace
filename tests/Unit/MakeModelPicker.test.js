import test from 'node:test';
import assert from 'node:assert/strict';
import makeModelPicker from '../../resources/js/make-model-picker.js';

const options = [
    { id: '1', name: 'Audi', count: 4, models: Array.from({ length: 12 }, (_, index) => ({ id: String(index + 1), name: `A${index + 1}`, count: index === 0 ? 4 : 0 })) },
    { id: '2', name: 'BMW', count: 8, models: [{ id: '20', name: '320', count: 8 }] },
    { id: '3', name: 'Empty make', count: 0, models: [] },
];

function picker(make = '', selected = []) {
    const state = makeModelPicker(options, make, selected);
    state.$nextTick = callback => callback();
    state.$refs = { trigger: { focus() {} }, makeSearch: { focus() {} }, modelSearch: { focus() {} } };
    return state;
}

test('initial state rejects foreign ids, sorts and deduplicates selections and summarises them', () => {
    const state = picker('1', ['4', '2', '1', '2', '20', '3']);
    assert.deepEqual(state.committedModels, ['1', '2', '3', '4']);
    assert.equal(state.summary, 'Audi: A1, A2 +2');
    assert.equal(picker('2').summary, 'BMW (all models)');
    assert.equal(picker('missing', ['1']).summary, 'Any make');
});

test('pending changes do not reach submitted values until Apply and closing discards them', () => {
    const state = picker('1', ['1']);
    state.show();
    state.chooseMake('2');
    assert.deepEqual(state.selected, []);
    state.toggle('20', true);
    assert.equal(state.committedMake, '1');
    assert.deepEqual(state.committedModels, ['1']);
    state.close();
    assert.equal(state.makeId, '1');
    state.show();
    state.chooseMake('2');
    state.toggle('20', true);
    state.apply();
    assert.equal(state.summary, 'BMW: 320');
    assert.deepEqual(state.committedModels, ['20']);
    assert.equal(state.open, false);
});

test('local searches filter names and popularity uses positive published counts', () => {
    const state = picker('1');
    assert.deepEqual(state.popularMakes.map(make => make.id), ['2', '1']);
    state.makeSearch = ' auDI ';
    assert.deepEqual(state.filteredMakes.map(make => make.id), ['1']);
    state.modelSearch = 'a12';
    assert.deepEqual(state.filteredModels.map(model => model.id), ['12']);
    state.modelSearch = 'no match';
    assert.deepEqual(state.filteredModels, []);
});

test('ten model cap applies across filtered lists and select all never exceeds it', () => {
    const state = picker('1');
    state.selectAll();
    assert.equal(state.selected.length, 0);
    for (let id = 1; id <= 11; id++) state.toggle(String(id), true);
    assert.equal(state.selected.length, 10);
    state.toggle('1', false);
    state.toggle('11', true);
    assert.deepEqual(state.selected, ['2', '3', '4', '5', '6', '7', '8', '9', '10', '11']);
    state.chooseMake('2');
    state.toggleAll(true);
    assert.equal(state.allSelected, true);
    state.toggleAll(false);
    assert.deepEqual(state.selected, []);
});

test('clear only changes applied fields after Apply and handles a make without models', () => {
    const state = picker('2', ['20']);
    state.show();
    state.clearSelection();
    assert.equal(state.summary, 'BMW: 320');
    state.apply();
    assert.equal(state.summary, 'Any make');
    assert.deepEqual(state.committedModels, []);
    state.show();
    state.chooseMake('3');
    assert.deepEqual(state.filteredModels, []);
    assert.equal(state.allSelected, false);
    state.apply();
    assert.equal(state.summary, 'Empty make (all models)');
});
