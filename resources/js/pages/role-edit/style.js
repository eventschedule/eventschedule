// The schedule form's Style tab (role/edit.blade.php), under its pickers: the look its fields are seeded with, the
// fonts a language leaves, the pane each background type opens, the two or three colours a Custom choice asks for, the
// header picture that belongs to the Banner style alone, and the row an answer is shown in. The pictures are
// style-pictures.js; the pickers and the preview are islands that read these fields (resources/js/style-studio.js).
//
// What it starts from is App\View\Schedules\StyleEditor's (`styleSetup` in the island). init() is called at the top
// of the entry; its first DOMContentLoaded handler calls seedLook() and the rest in their old order, and the form's
// one click, input and change handler calls them by the controls' data-action. Nothing runs when the module is loaded.

import { syncLogo } from './style-pictures.js';

var setup = null;
var allFonts = null;

export function init(config) {
    setup = config;
    allFonts = setup.fonts;

    document.addEventListener('style:sync', function () {
        toggleCustomColors();
        syncLogo();
    });
}

var languageSubsetMap = {
    'he': 'hebrew',
    'ar': 'arabic',
    'ru': 'cyrillic'
};

function filterFontsByLanguage(langCode) {
    var requiredSubset = languageSubsetMap[langCode];
    if (!requiredSubset) {
        return allFonts;
    }
    return allFonts.filter(function(font) {
        return font.subsets && font.subsets.indexOf(requiredSubset) !== -1;
    });
}

export function updateFontOptions() {
    var langCode = esVal(document.getElementById('language_code'));
    var filteredFonts = filterFontsByLanguage(langCode);
    var select = document.getElementById('font_family');
    var currentValue = select.value;

    select.innerHTML = '';
    filteredFonts.forEach(function(font) {
        var option = document.createElement('option');
        option.value = font.value;
        option.textContent = font.label;
        if (font.value === currentValue) {
            option.selected = true;
        }
        select.appendChild(option);
    });

    // If current font is not compatible, select the first available font. Said as a
    // change once the page has finished setting itself up (the Style tab's pickers and the
    // save bar both hear it); while it is setting up, it is not one.
    if (select.value !== currentValue) {
        select.selectedIndex = 0;
        if (window.FormKit && window.FormKit.isArmed()) {
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }
}

// The saved look, or the typed one after a refused save, put into the fields as the page gets ready.
export function seedLook() {
    esSetVal(document.getElementById('background'), setup.background);
    esSetVal(document.getElementById('background_colors'), setup.backgroundColors);

    // If stored background_colors doesn't match any preset option, select "Custom"
    var bgColors = document.getElementById('background_colors');
    var storedBgColors = setup.backgroundColors;
    if (storedBgColors && esVal(bgColors) !== storedBgColors) {
        esSetVal(bgColors, '');
        // Pre-populate custom color inputs from stored values
        var storedColors = storedBgColors.split(', ');
        if (storedColors.length >= 1) esSetVal(document.getElementById('custom_color1'), storedColors[0]);
        if (storedColors.length >= 2) esSetVal(document.getElementById('custom_color2'), storedColors[1]);
    }

    esSetVal(document.getElementById('font_family'), setup.fontFamily);
}

// The Background row shows the pane of the type chosen.
export function onChangeBackground() {
    var checked = document.querySelector('input[name="background"]:checked');
    var background = checked ? checked.value : '';

    ['aurora', 'image', 'gradient', 'solid'].forEach(function (type) {
        var pane = document.getElementById('style_background_' + type);
        if (pane) {
            pane.style.display = type === background ? '' : 'none';
        }
    });
}

// Aurora's own three colours are asked for only on Custom.
export function onChangeAuroraPalette() {
    var select = document.getElementById('aurora_palette');
    var custom = document.getElementById('aurora_custom_colors');
    if (select && custom) {
        custom.hidden = select.value !== 'custom';
    }
}

// "Try Aurora", beside the built-in pictures and under a picture too small for a wide
// window: chooses the type, as pressing its pill would. Nothing is saved until Save.
export function tryAurora() {
    var pill = document.getElementById('background_type_aurora');
    if (pill && ! pill.checked) {
        pill.checked = true;
        pill.dispatchEvent(new Event('input', { bubbles: true }));
        pill.dispatchEvent(new Event('change', { bubbles: true }));
    }
    onChangeBackground();
    if (pill) {
        pill.focus();
    }
}

// The two colours of a gradient of the owner's own are asked only while "Custom" is the
// gradient chosen.
function toggleCustomColors() {
    var colors = document.getElementById('background_colors');
    var custom = document.getElementById('custom_colors');
    if (colors && custom) {
        custom.style.display = colors.value === '' ? '' : 'none';
    }
}

// The header image belongs to the Banner style only. With another style chosen its
// pictures give way to one line that says so; the chosen value is kept and still posted.
export function toggleHeaderImageForStyle() {
    const styleRadio = document.querySelector('input[name="header_style"]:checked');
    const style = styleRadio ? (styleRadio.value || 'banner') : 'banner';
    const group = document.getElementById('style_header_image');
    const note = document.getElementById('style_header_image_note');
    if (group) {
        group.style.display = (style === 'banner') ? '' : 'none';
    }
    if (note) {
        note.hidden = style === 'banner';
    }
}

// The Style tab's rows. Branding is always on the page; Header (advanced), Background, Events
// (animation) and Custom CSS open in place.
export function showStyleTab(tabName) {
    if (tabName === 'animation' || tabName === 'background' || tabName === 'advanced' || tabName === 'css') {
        window.FormKit.openRow('style', tabName);
    } else {
        window.FormKit.closeRows('style');
    }
}
