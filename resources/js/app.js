import Alpine from 'alpinejs';
import axios from 'axios';
import modelPicker from './model-picker.js';
import makeModelPicker from './make-model-picker.js';

window.Alpine = Alpine;
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

Alpine.data('modelPicker', modelPicker);
Alpine.data('makeModelPicker', makeModelPicker);

Alpine.start();
