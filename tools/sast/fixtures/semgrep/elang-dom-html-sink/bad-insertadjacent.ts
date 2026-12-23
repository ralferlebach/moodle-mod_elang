// Fixture (#54 DoD2): insertAdjacentHTML with a dynamic string.
export const append = (element: HTMLElement, label: string): void => {
    element.insertAdjacentHTML('beforeend', `<span>${label}</span>`);
};
