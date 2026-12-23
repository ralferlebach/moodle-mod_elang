// Fixture (#54 DoD2): text rendered as a child; React escapes it.
import React from 'react';

export const Note = ({text}: {text: string}) => <div className="note">{text}</div>;
