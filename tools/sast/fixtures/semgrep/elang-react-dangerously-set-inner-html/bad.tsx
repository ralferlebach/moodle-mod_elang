// Fixture (#54 DoD2): a string rendered as HTML by React.
import React from 'react';

export const Note = ({text}: {text: string}) => <div dangerouslySetInnerHTML={{__html: text}} />;
