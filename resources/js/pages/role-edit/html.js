// Text written into markup a module builds by hand: the characters that would be read as markup,
// escaped by the browser itself. Shared by the schedule form's modules and its entry.

export function escapeHtml(str) {
    if (!str) return '';
    var div = document.createElement('div');
    div.appendChild(document.createTextNode(str));
    return div.innerHTML;
}
