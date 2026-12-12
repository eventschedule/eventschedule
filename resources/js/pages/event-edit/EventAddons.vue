<template>
    <div v-for="(addon, aIndex) in addons" :key="addon._key" class="mb-4 p-4 bg-gray-50 dark:bg-gray-800 rounded-lg">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ words.name }}</label>
                <input type="text" v-model="addon.type" :name="`addons[${aIndex}][type]`" required
                    class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ words.price }}</label>
                <input type="number" v-model="addon.price" :name="`addons[${aIndex}][price]`" step="0.01" min="0"
                    class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ words.quantity }}</label>
                <input type="number" v-model="addon.quantity" :name="`addons[${aIndex}][quantity]`" min="0" :placeholder="words.unlimited"
                    class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] text-sm">
            </div>
        </div>
        <div class="mt-3">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ words.description }}</label>
            <textarea v-model="addon.description" :name="`addons[${aIndex}][description]`" rows="2"
                class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] text-sm"></textarea>
        </div>
        <div class="mt-3">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ words.url }}</label>
            <input type="url" v-model="addon.url" :name="`addons[${aIndex}][url]`" placeholder="https://..."
                class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] text-sm" />
        </div>
        <div class="mt-3">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ words.image }}</label>
            <div v-if="addon.image_url" class="mb-2 relative inline-block">
                <img :src="addon.image_url" :alt="addon.type" style="max-height: 80px" class="rounded-lg border border-gray-200 dark:border-gray-600" />
                <button type="button" @click="removeAddonImage(aIndex)" style="width: 20px; height: 20px; min-width: 20px; min-height: 20px;" class="absolute -top-2 -right-2 bg-red-500 hover:bg-red-600 text-white rounded-full flex items-center justify-center">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
            <div v-if="!addon.image_url">
                <button type="button" @click="chooseAddonImage(addon)"
                    class="inline-flex items-center px-3 py-1.5 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-200 text-sm font-medium rounded-lg transition-colors border border-gray-300 dark:border-gray-600">
                    <svg class="w-4 h-4 ltr:mr-1.5 rtl:ml-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                    </svg>
                    {{ words.choose_file }}
                </button>
            </div>
            <input type="file" :ref="(el) => keep(fileInputs, addon._key, el)"
                accept="image/png, image/jpeg, image/gif, image/webp" class="hidden"
                @change="onAddonFileChange(aIndex, $event)" />
            <input type="hidden" v-if="addon.image_url && addon.image_url.startsWith('data:')" :name="`addon_image_data[${aIndex}]`" :value="addon.image_url">
            <input type="hidden" :name="`addons[${aIndex}][remove_image]`" :value="addon.remove_image ? 1 : 0" />
        </div>
        <div v-if="addon.max_per_order !== null && addon.max_per_order !== undefined" class="mt-3">
            <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.max_per_order }}</label>
            <div class="mt-2 p-3 border border-gray-200 dark:border-gray-600 rounded-lg">
                <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl block w-full sm:w-48" dir="auto" autocomplete="off" type="number" min="1" step="1" v-model.number="addon.max_per_order">
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ words.max_per_order_help }}</p>
                <div class="mt-2 flex justify-end">
                    <button type="button" @click="removeAddonMaxPerOrder(aIndex)" class="text-red-600 hover:text-red-800 dark:text-red-400 text-sm">
                        {{ words.remove }}
                    </button>
                </div>
            </div>
        </div>
        <input type="hidden" :name="`addons[${aIndex}][max_per_order]`" :value="(addon.max_per_order === null || addon.max_per_order === undefined || addon.max_per_order === '') ? '' : addon.max_per_order">
        <div class="mt-2 flex justify-between items-center">
            <input type="hidden" :name="`addons[${aIndex}][id]`" :value="addon.id">
            <button type="button" @click="addAddonMaxPerOrder(aIndex)" class="text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)]" v-if="addon.max_per_order === null || addon.max_per_order === undefined">
                + {{ words.add_limit }}
            </button>
            <div v-else></div>
            <button type="button" @click="removeAddon(aIndex)" class="text-red-600 hover:text-red-800 dark:text-red-400 text-sm">
                {{ words.remove }}
            </button>
        </div>
    </div>

    <button type="button" @click="addAddon"
        class="mt-2 text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)]">
        + {{ words.add_add_on }}
    </button>
</template>

<script setup>
// The add-ons of the event form's Tickets tab (event/edit), drawn on the form's own Vue app
// (tools/vite-page-vue.mjs). The add-ons are the form's: the Tickets row's summary, the presets,
// the save bar, the unsaved-changes watch and a refused save read them, so they are handed in and
// edited in place. A picture chosen is drawn smaller and sent as text beside its row
// (addon_image_data), so a refused save can give it back. App\View\Events\TicketExtrasEditor says
// the words.
const EventEditConfig = window.EventEditConfig;

const props = defineProps({
    addons: { type: Array, required: true },
    setup: { type: Object, required: true },
});

const words = props.setup.words;

// Each add-on's file field, by the add-on's own key.
const fileInputs = new Map();

function keep(elements, key, el) {
    if (el) {
        elements.set(key, el);
    } else {
        elements.delete(key);
    }
}

function chooseAddonImage(addon) {
    fileInputs.get(addon._key).click();
}

function addAddon() {
    props.addons.push({
        id: null,
        _key: 'new_' + Date.now() + '_' + props.addons.length,
        type: '',
        quantity: null,
        max_per_order: null,
        price: null,
        description: '',
        image_url: null,
        url: '',
        remove_image: false,
    });
}

function removeAddon(index) {
    props.addons.splice(index, 1);
}

function addAddonMaxPerOrder(addonIndex) {
    props.addons[addonIndex].max_per_order = 1;
}

function removeAddonMaxPerOrder(addonIndex) {
    props.addons[addonIndex].max_per_order = null;
}

function removeAddonImage(aIndex) {
    if (!confirm(EventEditConfig.t.are_you_sure)) return;
    props.addons[aIndex].remove_image = true;
    props.addons[aIndex].image_url = null;
    var fileInput = fileInputs.get(props.addons[aIndex]._key);
    if (fileInput) fileInput.value = '';
}

function onAddonFileChange(aIndex, event) {
    var file = event.target.files[0];
    if (file) {
        props.addons[aIndex].remove_image = false;

        var reader = new FileReader();
        reader.onload = (e) => {
            var img = new Image();
            img.onload = () => {
                var maxDim = 1200;
                var w = img.width;
                var h = img.height;
                if (w > maxDim || h > maxDim) {
                    if (w > h) {
                        h = Math.round(h * maxDim / w);
                        w = maxDim;
                    } else {
                        w = Math.round(w * maxDim / h);
                        h = maxDim;
                    }
                }
                var canvas = document.createElement('canvas');
                canvas.width = w;
                canvas.height = h;
                canvas.getContext('2d').drawImage(img, 0, 0, w, h);
                props.addons[aIndex].image_url = canvas.toDataURL('image/jpeg', 0.85);
            };
            img.src = e.target.result;
        };
        reader.readAsDataURL(file);
    }
}
</script>
