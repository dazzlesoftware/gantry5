# Layout manager: rearranging layouts

The layout manager (Outlines > Layout) edits the structure of a page: page regions (sections, containers,
offcanvas), rows, columns and the particles, positions and system particles in them. It has **no drag and drop**:
everything is done with the keyboard, by click or tap, from a menu, from a dialog or from a tree, and every change goes
through a single layer that keeps the structure valid and makes it undoable. Nothing in the layout moves or changes
size until a destination or an action has been chosen.

The editor is shared code (`platforms/common/application/lm/`). It works the same on Joomla, WordPress, Grav and
phpBB and with any theme: it reads the structure from the layout DOM, not from theme-specific markup.

## Using it

### The actions menu

Every element has an actions button (`⋯`, or the row's name in the row header). Its menu lists only what is possible
for that element, in this order:

| Entry | For | What it does |
| --- | --- | --- |
| Configure | particles, positions, sections, containers, divs | the element's own settings |
| Row settings / Change column layout | rows | id, classes, gutters, alignment / the column split picker |
| Responsive settings | columns and the content alone in a column | width, offset and order per breakpoint, vertical alignment |
| Add content / Add particle / Add row | columns, rows, sections, containers, divs | the particle picker, then where it goes (below) / the row picker |
| Wider / Narrower column | columns and the content alone in a column | one twelfth more or less, traded with the next column (the previous one for the last column) |
| Equal column widths / Reset column widths | rows of 2 or more columns | equal spans (the first columns get the remainder) / equal spans without responsive widths, auto/fill, offsets, order or alignment |
| Move… | anything movable | click-to-move (below) |
| Move to… | anything movable | the Move To dialog (below) |
| Move left / right / up / down, first / last, to the row above / below | depending on the element | one step, as with Alt+arrow keys |
| Duplicate | particles, columns, rows, sections | copies with new ids; system particles (page content, messages) are never copied |
| Enable / Disable | particles and positions | the particle's *enabled* attribute |
| Delete | anything not locked | removes the element and everything in it |

Locked elements (inherited from another outline, or the children of a section that inherits its rows) show a note
instead of changes.

The row header also has **Move up** and **Move down** buttons; on narrow rows only the menu stays (everything is in it).
Particles have a small bar under their name with the moves that are possible: **←** **→** for particles side by side
(each in its own column), **↑** **↓** for particles stacked in a column, then their settings and the menu.

### Click-to-move

*Move…* highlights the element and puts a button (an insertion slot) at every valid destination: between page
regions, between rows, between columns, above or below content in a column, and inside empty sections, rows and
columns. Choose a slot to move there, by click, tap or Tab + Enter. **Escape**, the **Cancel** button of the bar
at the bottom of the screen, or choosing the moving element again leaves without changes.

The slots are drawn on an overlay layer above the layout (`.lm-move-layer`), positioned from the layout's own
geometry: a thin line with a **+** button between elements (vertical between columns, horizontal between rows and
regions) and a highlighted outline for *inside*. Nothing is inserted into the rows, so no column moves, wraps or
changes width while choosing, and **Cancel** leaves the layout markup exactly as it was. The overlay follows window
resizes.

### Add Particle

*Add particle* (rows, columns, sections, containers and divs) and the **+** of an empty column:

1. the particle picker opens: search, then choose a particle or position;
2. where it goes, when the element offers more than one place: a new column at the start or end of the row, below the
   content of one of its columns, or a new full-width row at the top or bottom of the section;
3. **Add** inserts it as one undo step and opens its settings. Cancelling the picker or the place dialog changes nothing.

A new column in a row takes its share of the row: the spans of that row are rebalanced proportionally (the same rule as
a column moved into a row). No other row changes.

### Column widths

Columns are sized from the menu and the *Responsive settings* dialog, never by dragging:

- **Responsive settings**: width 1–12, automatic or fill, per breakpoint; offset, order and vertical alignment;
- **Wider / Narrower**: one twelfth at a time, traded with one neighbour only; a column never goes below 1;
- **Equal column widths** and **Reset column widths** on rows (see the menu table).

Moves only rebalance the rows they change (a column leaving or joining a row); every other row keeps its widths.

### Move To dialog

*Move to…* picks the destination from lists instead of pointing at it: **Region** (container / section), **Section**,
**Row** and **Position**. Each list holds valid destinations only and narrows the next; the summary under the lists
says where the element will go.

### Reorder tree

The **Reorder** toolbar button opens a tree of the whole layout next to it (remembered per browser):

- expand and collapse (arrow keys, `*` expands the siblings, the *Expand all* / *Collapse all* buttons), search;
- flags for **inherited**, **locked**, **system** and **disabled** elements;
- inline buttons for *earlier*, *later*, *Move to…* and the actions menu;
- **Alt+arrow keys** move the focused element, **Space** selects several elements of the same kind; the selection bar
  moves them together (Move to…, Move…) or deletes them;
- focusing an item highlights the element in the layout. The tree is rebuilt after every change, undo and redo.

### Undo, redo and unsaved changes

Every change, including a multi-element move, is one undo step. The *Unsaved changes* indicator shows while the
layout differs from the saved one.

| Keys | Action |
| --- | --- |
| Ctrl+Z (⌘Z) | Undo |
| Ctrl+Shift+Z (⌘⇧Z), Ctrl+Y | Redo |
| Alt+← / → | Move a column (or the content alone in it) left / right |
| Alt+↑ / ↓ | Move a row, a section or stacked content up / down; a column to the row above / below |
| Alt+Home / End | Move to the first / last position |
| Shift+F10, the Menu key | Open the actions menu of the focused element |
| Escape | Leave click-to-move, close the menu, clear the selection |

The shortcuts are not taken while typing in a text field or while a dialog is open. The toolbar's *Keyboard
shortcuts* disclosure lists them.

### Bootstrap row and column settings

The settings are stored in the layout and rendered as Bootstrap 5 classes by the Genesis Core layout templates
(`engines/common/genesis-core/templates/layout/grid.html.twig` and `block.html.twig`), so the frontend changes, not only
the admin. Breakpoints are the framework's: `xs`, `sm`, `md`, `lg`, `xl`.

| Setting | Stored as | Frontend classes |
| --- | --- | --- |
| Column width | `columns.{bp}`: 1–12 | `col-{bp}-N` (xs: `col-N`; a column narrower than 12 stacks below md unless sm/md is set) |
| Automatic / fill width | `sizing.{bp}`: `auto` / `fill` | `col-{bp}-auto` / `col-{bp}` |
| Offset | `offset.{bp}`: 0–11 | `offset-{bp}-N` (no `offset-0` on xs) |
| Order | `order.{bp}`: `first`, `last`, 0–5 | `order-{bp}-*` |
| Column vertical alignment | `align`: start, center, end, stretch, baseline | `align-self-*` |
| Row gutters | `gutter.x`, `gutter.y`: 0–5 | `gx-N`, `gy-N` |
| Row horizontal alignment | `justify`: start, center, end, between, around, evenly | `justify-content-*` |
| Row vertical alignment | `align` | `align-items-*` |
| Row id and classes | `id`, `class` | `id`, `class` |

Values outside these lists are ignored by the templates. *Order* changes only the visual order at that breakpoint;
screen readers and keyboard users follow the order of the layout, so rearrange the layout when the order matters for
reading.

## Architecture

```
     menus, buttons, keyboard     click-to-move     Move To dialog     reorder tree      Add Particle
           (editor.js)            (move-mode.js)    (move-dialog.js)  (reorder-tree.js)  (add-content.js)
                \                      |                 |                  |                 /
                 +---------------------+--------+--------+------------------+-----------------+
                                                         |
                                           LayoutOperations (operations.js)
                                transaction · move · moveMany · step · remove · duplicate · update
                                                         |
                                      structure rules (structure.js): plan(), destinations()
                                                         |
                               the layout DOM ([data-lm-root])  ←→  Builder (builder.js)  →  LMHistory
```

- **The layout DOM is the state.** `builder.serialize()` reads it; the history (`history.js`) stores serialized
  snapshots; undo is `builder.reset(snapshot)`.
- **`structure.js`** knows the hierarchy and nothing else: block types, parents and children, locked and inheriting
  elements, and `plan(node, {target, position})`, which says whether a move is valid and what it does:
  `{unit, parent, reference, wrap, fill}`. `destinations(node)` lists every valid destination (deduplicated), which is
  what click-to-move, the Move To dialog and the menus show.
- **`operations.js`** (`LayoutOperations`) is the only code that changes the structure. Every change runs in a
  `transaction(message, callback)`: nested transactions join the outer one, a callback returning `false` records
  nothing; afterwards the layout is tidied, one history step is pushed, a `change` event is emitted and the message is
  announced to screen readers.
- **`editor.js`** (`LayoutEditor`) wires the UI to the operations: the actions menus, the toolbar, shortcuts,
  selection and focus, the announcer (`[data-lm-announcer]`, `role="status"`), the unsaved indicator.

### Structure rules

`plan()` refuses anything that would make an invalid structure:

- an element cannot move into itself or its descendants (no circular nesting), next to itself (no-op), or into or out
  of a locked or inheriting element;
- page regions (sections, containers, offcanvas) move only between page regions; containers and offcanvas stay at
  the top level;
- rows go between rows, into empty sections, containers, divs and empty columns;
- a row holds at most 12 columns; sections in columns (the main/sidebar layout) and content never share a row;
- particles, positions, spacers, system particles and widgets go between columns (a new column is created), between
  rows (a new row and column), into empty columns and rows, and above or below content in a column (stacked).

Content that is alone in its column moves *with* its column (the column's widths and settings go along); stacked
content moves alone.

After every transaction, `tidy()` removes rows left without columns (unless they are a section's only row), gives
every section, container and div a row, removes columns emptied by a move (except in fixed preset rows), and
rebalances the spans of the rows the transaction changed so they sum to 12. Rows the transaction did not touch keep
their stored spans. Ids stay unique: duplicates get new ids from the builder, and copies drop the layout-type ids
(`attributes.id`) and system particles.

### Using the operations from code

```js
import lm from './lm/index.js';               // or the editor passed to your code
const ops = lm.editor.operations;

ops.canMove(node);                            // any valid destination?
ops.destinations(node);                       // [{target, position: 'before' | 'after' | 'inside'}]
ops.steps(node);                              // {up, down, left, right, first, last}: destination or null
ops.move(node, { target, position: 'after' }); // null when invalid; one undo step
ops.moveMany([a, b], { target, position: 'before' });
ops.step(node, 'down');
ops.duplicate(node);
ops.remove(node);
ops.setEnabled(particle, false);
ops.update(block, 'Width changed', (mapped) => { mapped.setAttribute('columns.md', 6); });

// Several changes as one undo step:
ops.transaction('Rows swapped', () => {
    ops.move(rowA, { target: rowB, position: 'after' });
    ops.move(rowC, { target: rowA, position: 'before' });
});

ops.on('change', ({ message }) => { /* refresh your UI */ });
```

`node` is the element in the layout (`[data-lm-id]`). Never change the layout DOM directly: the history, the
unsaved indicator and the tree would not follow.

### Extending

- **A new menu entry**: add it in `LayoutEditor.itemsFor()` (`{label, icon, run, danger, separator, hint, shortcut}`),
  doing its change through `operations`. Add its label to the translations (below).
- **A new block type**: render it in `lm/blocks/`, then decide in `structure.js` whether it is content
  (`CONTENT_TYPES`), a page region (`REGION_TYPES`) or a container type, and which parents accept it
  (`acceptsChildren`, `gridAccepts`, `rowParentAccepts`). `plan()` and every UI follow from those rules.
- **A new row or column setting**: store it in the block / grid attributes in `layout-settings.js`, render it in the
  layout templates, and add the key to `COLUMN_LAYOUT_KEYS` (operations.js) if particle settings must not overwrite it.

### Translations

The interface strings are `GENESIS_PLATFORM_JS_LM_*` (JavaScript) and `GENESIS_PLATFORM_LM_*` (the toolbar). A new
JavaScript string goes into `platforms/common/translations/en/platform.yaml`, the map in
`platforms/common/templates/partials/js-translations.html.twig`, Joomla's `en-GB.com_genesis.ini` and the phpBB copies
(`platforms/phpbb/genesis/admin/common/…` and `platforms/phpbb/genesis/admin/templates/partials/js-translations.html.twig`).

### Accessibility

- Every control is a button with an accessible name; the actions menu follows the WAI-ARIA menu pattern (arrow keys,
  Home/End, type-ahead, Escape returns the focus to its button) and the tree the tree pattern
  (`aria-expanded`, `aria-selected`, roving tabindex).
- Changes, undo and redo are announced through a polite live region; after a move the focus returns to the moved
  element (its tree item or its actions button).
- Click-to-move slots are real buttons in document order, so they work with a keyboard, a switch or touch.
- Row header buttons for impossible moves are `aria-disabled`; an impossible keyboard move is announced instead of
  failing silently.

## Tests

| What | Where |
| --- | --- |
| Structure rules and operations | `tests/js/admin/lm/operations.test.js` (the Pulse default layout: `pulse-layout.json`) |
| Editor, menus, click-to-move, Move To, tree, settings, shortcuts | `tests/js/admin/lm/editor.test.js` |
| No drag and drop, stable move mode, Add Particle, column widths | `tests/js/admin/lm/editor.test.js` |
| Layout page state: Clear Layout, empty rows, unsaved changes | `tests/js/admin/lm/layoutmanager.test.js` |
| Settings saved with the layout | `tests/integration/Component/Layout/Format3Test.php` |
| Frontend classes of the settings | `tests/integration/Layouts/PageRenderingTest.php` |
| Real sites (keyboard, touch, Move To, tree, save and reload, frontend order, screenshots) | `tests/e2e/specs/admin-layout-manager.spec.ts` (`@mutating`) |

Run them with `npx vitest run tests/js/admin/lm`, `php bin/test --suite=integration` and `bin/e2e` (see
`tests/e2e/README.md`).
