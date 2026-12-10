// Fixture (#54 DoD2): an unchecked URL from data becomes a link target.
export const link = (anchor, data) => {
    anchor.href = data.url;
};
