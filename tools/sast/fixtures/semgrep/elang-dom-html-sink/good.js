// Fixture (#54 DoD2): text and nodes instead of HTML strings. Nothing may be reported.
export const show = (element, data) => {
    element.innerHTML = '';
    const bold = document.createElement('b');
    bold.textContent = data.name;
    element.appendChild(bold);
};
