// The schedule form's announcement bar (Details > Announcement bar in role/edit.blade.php): the message and
// where it shows go with the switch. The server draws them as the switch stands; the entry calls init() at the
// top level while the module runs, and nothing runs when the module is loaded.

export function init() {
    // Toggle banner message fields visibility
    var bannerToggle = document.querySelector('input[name="banner_enabled"][type="checkbox"]');
    var bannerMessageWrapper = document.getElementById('banner-message-wrapper');
    if (bannerToggle && bannerMessageWrapper) {
        bannerToggle.addEventListener('change', function() {
            bannerMessageWrapper.style.display = this.checked ? '' : 'none';
        });
    }
}
