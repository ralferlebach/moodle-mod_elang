// Fixture (#54 DoD2): an https URL and a click handler. Nothing may be reported.
export const link = (element, onclick) => {
    element.setAttribute('href', 'https://moodle.org/');
    element.addEventListener('click', onclick);
};
