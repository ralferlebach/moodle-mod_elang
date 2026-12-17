"""Bind a reviewed equivalent mutant to one occurrence (#49 AK4).

Used by mutation_report.py (Infection) and stryker_report.py (Stryker).

A reviewed equivalent is identified by a key without line numbers (file,
mutator and the code before and after), so that a line moved by an
unrelated edit keeps its review. The same key can, however, occur at more
than one place of a file - the same `(int) $x` cast or `return false;` in
two functions - and a review of one place must not cover the other. So:

* a key that occurs once among all mutants of the run (any status) is
  matched by the key alone, unless the entry names a function, which then
  has to match as well;
* a key that occurs more than once is matched only by an entry that names
  the enclosing function ("function") and, if the key occurs more than once
  in that function too, its position there ("occurrence", 1-based, in source
  order). An entry without them matches none of the places: the survivor
  counts as unreviewed, and the run fails until each place is reviewed.

The enclosing function is read from the source: the innermost named
function or method whose body is open at the mutated line (PHP `function
name(`, TypeScript and JavaScript `function name(`, `name(...) {` methods,
`name = (...) =>` and `name: (...) =>`), braces counted outside strings and
comments. Anonymous closures belong to the function around them. Code
outside any function has the function "" (file level).

Not part of the plugin: excluded from release archives by .gitattributes.
"""

import re

DECLARATION = re.compile(
    r'(?:\bfunction\s*&?\s*(?P<php>[A-Za-z_]\w*)\s*\('
    r'|^\s*(?:export\s+)?(?:default\s+)?(?:async\s+)?function\s*\*?\s*(?P<js>[A-Za-z_$][\w$]*)\s*[<(]'
    r'|^\s*(?:(?:public|private|protected|static|readonly|async|override)\s+)*(?P<method>[A-Za-z_$][\w$]*)\s*'
    r'(?:<[^>]*>)?\([^;]*\)\s*(?::\s*[^={;]+)?\{\s*$'
    r'|^\s*(?:export\s+)?(?:const|let|var)?\s*(?P<arrow>[A-Za-z_$][\w$]*)\s*[:=]\s*(?:async\s+)?'
    r'(?:\([^)]*\)|[A-Za-z_$][\w$]*)\s*(?::\s*[^=]+)?=>)')

KEYWORDS = {'if', 'for', 'foreach', 'while', 'switch', 'catch', 'return', 'function', 'elseif', 'else', 'do', 'try'}


STRINGS = re.compile(r"""'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*"|`(?:\\.|[^`\\])*`|//.*$|#(?!\[).*$|/\*.*?\*/""")


def enclosing_function(lines, lineno):
    """Name of the innermost named function whose body is open at 1-based line
    lineno of a file's lines, '' at file level. Braces are counted outside
    string literals and comments; a declaration owns the first brace after it."""
    stack = []
    depth = parens = 0
    pending = None
    incomment = False
    for text in lines[:max(lineno - 1, 0)]:
        if incomment:
            if '*/' not in text:
                continue
            text = text[text.index('*/') + 2:]
            incomment = False
        code = STRINGS.sub('""', text)
        if '/*' in code:
            code, incomment = code[:code.index('/*')], True
        match = DECLARATION.search(code)
        if match:
            name = next(value for value in match.groupdict().values() if value)
            if name not in KEYWORDS:
                pending, parens = name, 0
                code = code[match.start():]
        for char in code:
            if char == '(':
                parens += 1
            elif char == ')':
                parens -= 1
            elif char == '{':
                depth += 1
                # The body is the first brace outside the parameter list (a
                # destructured parameter has braces of its own).
                if pending is not None and parens <= 0:
                    stack.append((pending, depth))
                    pending = None
            elif char == '}':
                if stack and stack[-1][1] == depth:
                    stack.pop()
                depth -= 1
            elif char == ';' and pending is not None and depth >= 0:
                # A declaration without a body (abstract, interface, an arrow
                # with an expression body): it encloses nothing.
                pending = None
    return stack[-1][0] if stack else ''


def places(mutants, key, function_of):
    """For every mutant: (key, function, occurrence, ambiguous).

    mutants: every mutant of the run, any status; key(m) its review key;
    function_of(m) its enclosing function. Occurrence counts the mutants
    with the same key and function in source order (line, then column)."""
    by_key = {}
    for mutant in mutants:
        by_key.setdefault(key(mutant), []).append(mutant)
    result = {}
    for k, group in by_key.items():
        by_function = {}
        for mutant in sorted(group, key=lambda m: (m['line'], m.get('column', 0))):
            by_function.setdefault(function_of(mutant), []).append(mutant)
        for function, same in by_function.items():
            for index, mutant in enumerate(same, start=1):
                result[id(mutant)] = (k, function, index if len(same) > 1 else None, len(group) > 1)
    return result


def matches(entry, place):
    """Whether a reviewed entry covers this place."""
    _, function, occurrence, ambiguous = place
    if 'function' in entry and entry['function'] != function:
        return False
    if ambiguous and 'function' not in entry:
        return False
    if occurrence is not None and entry.get('occurrence') != occurrence:
        return False
    return True
