// The event form's script (resources/views/event/edit.blade.php), moved out of the page's inline
// <script> blocks into the Vite build (docs/REFACTOR_PLAN.md, F1 stage A: a verbatim relocation).
//
// Every value the server wrote into the old inline code is in ONE nonce'd data island in the page,
// window.EventEditConfig, printed just above the form's main script; each place that held an
// interpolation reads it from there. A block the page printed only under a Blade @if runs here
// only when the island says so (a flag, or the sub-object that @if prints).
//
// Load order is part of the behaviour. This module is listed ahead of resources/js/app.js and
// ahead of public/js/searchable-select.js (layouts/app reads `page_vite_entries` off the request,
// which event/edit sets), so it runs after every inline script and before those two, as close as
// a module can come to where the inline code ran. Vue is still the global build
// (public/js/vue.global.prod.js, a classic script in the head) until every Vue consumer on the
// page has moved; this file reads `Vue` from the window.
//
// A module is strict mode and its top-level names are its own: anything another script or an
// inline handler reads is put on window explicitly.

const EventEditConfig = window.EventEditConfig;

// Save as template: the name modal (the page prints it on a saved event of a Pro schedule).
if (EventEditConfig.saveAsTemplate) {
      // Capture-phase delegation: the trigger buttons live inside .pop-up-menu (whose bubble-phase
      // handler calls stopPropagation) and inside the Vue #app (which re-renders the nodes), so a
      // document-level capture listener is the only robust, CSP-compliant option.
      (function () {
          function openModal() {
              var modal = document.getElementById('save-as-template-modal');
              if (! modal) return;
              modal.classList.remove('hidden');
              var input = document.getElementById('save-as-template-input');
              if (input) { input.focus(); input.select(); }
          }
          function closeModal() {
              var modal = document.getElementById('save-as-template-modal');
              if (modal) modal.classList.add('hidden');
          }
          document.addEventListener('click', function (e) {
              if (! e.target.closest) return;
              if (e.target.closest('.js-save-as-template-open')) { openModal(); }
              else if (e.target.closest('.js-save-as-template-close')) { closeModal(); }
          }, true);
          document.addEventListener('keydown', function (e) {
              if (e.key === 'Escape') closeModal();
          });
      })();
}

// The AI details modal's three callbacks (the page prints the modal only where AI details is on).
if (EventEditConfig.ai) {
window.getEventDetailsExtraData = function() {
    var descTextarea = document.getElementById('description');
    var descValue = descTextarea && descTextarea._easyMDE ? descTextarea._easyMDE.value() : (descTextarea ? descTextarea.value : '');
    var startsAt = document.getElementById('starts_at');
    var duration = document.getElementById('duration');
    var categoryId = document.getElementById('category_id');
    return {
        name: document.getElementById('event_name').value,
        short_description: document.getElementById('short_description').value,
        schedule_name: EventEditConfig.ai.scheduleName,
        schedule_type: EventEditConfig.ai.scheduleType,
        description: descValue,
        event_id: EventEditConfig.ai.eventHash,
        starts_at: startsAt ? startsAt.value : '',
        duration: duration ? duration.value : '',
        category_id: categoryId ? categoryId.value : '',
        venue_name: document.querySelector('input[name="venue_name"]')?.value || '',
        venue_address1: document.querySelector('input[name="venue_address1"]')?.value || '',
        venue_city: document.querySelector('input[name="venue_city"]')?.value || ''
    };
};

window.getEventDetailsCurrentValues = function() {
    var values = [];
    var categorySelect = document.getElementById('category_id');
    if (categorySelect && categorySelect.value) values.push('category_id');
    var shortDesc = document.getElementById('short_description');
    if (shortDesc && shortDesc.value.trim()) values.push('short_description');
    var descTextarea = document.getElementById('description');
    var descValue = descTextarea && descTextarea._easyMDE ? descTextarea._easyMDE.value() : (descTextarea ? descTextarea.value : '');
    if (descValue.trim()) values.push('description');
    var flyerExisting = document.getElementById('flyer_image_existing');
    var flyerFileInput = document.getElementById('flyer_image');
    if (flyerExisting || (flyerFileInput && flyerFileInput.files && flyerFileInput.files.length > 0)) values.push('flyer_image');
    return values;
};

window.handleAiEventDetailsResults = function(data) {
    if (data.category_id) {
        var select = document.getElementById('category_id');
        select.value = data.category_id;
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }
    if (data.short_description) {
        var el = document.getElementById('short_description');
        el.value = data.short_description;
        el.dispatchEvent(new Event('input', { bubbles: true }));
    }
    if (data.description) {
        var textarea = document.getElementById('description');
        if (textarea._easyMDE) {
            textarea._easyMDE.value(data.description);
        } else {
            textarea.value = data.description;
        }
    }
    if (data.flyer_image_url) {
        var existingDiv = document.getElementById('flyer_image_existing');
        if (existingDiv) {
            var img = document.getElementById('flyer_preview');
            if (img) {
                if (!img.dataset.originalSrc) {
                    img.dataset.originalSrc = img.src;
                    img.dataset.originalLightboxSrc = img.getAttribute('data-lightbox-src') || '';
                }
                img.src = data.flyer_image_url;
                img.setAttribute('data-lightbox-src', data.flyer_image_url);
            }
        } else {
            var container = document.createElement('div');
            container.id = 'flyer_image_existing';
            container.className = 'relative inline-block mt-4 pt-1';

            var img = document.createElement('img');
            img.src = data.flyer_image_url;
            img.alt = EventEditConfig.ai.flyerImageAlt;
            img.style.maxHeight = '120px';
            img.className = 'rounded-lg border border-gray-200 dark:border-gray-600';
            img.id = 'flyer_preview';
            container.appendChild(img);

            var deleteBtn = document.createElement('button');
            deleteBtn.type = 'button';
            deleteBtn.id = 'delete-flyer-btn';
            deleteBtn.dataset.url = data.delete_url;
            deleteBtn.dataset.hash = EventEditConfig.ai.eventHash;
            deleteBtn.dataset.token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            deleteBtn.style.cssText = 'width: 20px; height: 20px; min-width: 20px; min-height: 20px;';
            deleteBtn.className = 'absolute -top-2 -right-2 bg-red-500 hover:bg-red-600 text-white rounded-full flex items-center justify-center';
            deleteBtn.innerHTML = '<svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>';
            deleteBtn.addEventListener('click', function() {
                deleteFlyer(this.dataset.url, this.dataset.hash, this.dataset.token, this.parentElement);
            });
            container.appendChild(deleteBtn);

            var flyerSection = document.getElementById('flyer_image_choose');
            if (flyerSection) {
                flyerSection.parentNode.insertBefore(container, flyerSection.nextSibling);
            }
        }
        var chooseDiv = document.getElementById('flyer_image_choose');
        if (chooseDiv) chooseDiv.style.display = 'none';

        if (data.flyer_image_filename) {
            var existingInput = document.getElementById('ai_flyer_image');
            if (existingInput) existingInput.remove();
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ai_flyer_image';
            input.id = 'ai_flyer_image';
            input.value = data.flyer_image_filename;
            document.getElementById('edit-form').appendChild(input);
        }
    }
};
}
