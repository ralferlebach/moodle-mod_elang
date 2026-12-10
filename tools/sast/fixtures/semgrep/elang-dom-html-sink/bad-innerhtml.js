// Fixture (#54 DoD2): server data parsed as HTML.
export const show = (element, data) => {
    element.innerHTML = '<b>' + data.name + '</b>';
};
