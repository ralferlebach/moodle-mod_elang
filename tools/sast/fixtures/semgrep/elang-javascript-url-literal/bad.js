// Fixture (#54 DoD2): a javascript: URL in script.
export const link = (element) => {
    element.setAttribute('href', 'javascript:alert(1)');
};
