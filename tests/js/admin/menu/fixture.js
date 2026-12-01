// Menu editor markup modelled on platforms/common/templates/pages/menu/menu.html.twig
// and templates/menu/{base,columns,list,item}.html.twig.

export const ordering = () => ({
    '': [['home', 'about', 'extra-1']],
    about: [['about/team', 'about/jobs'], ['about/press']],
    'about/team': [['about/team/a', 'about/team/b', 'about/team/c']]
});

export const items = () => ({
    home: { id: 'home', title: 'Home', type: 'component' },
    about: { id: 'about', title: 'About', type: 'component', columns: [50, 50] },
    'extra-1': { id: 'extra-1', title: 'Logo', type: 'particle', particle: 'logo' },
    'about/team': { id: 'about/team', title: 'Team', type: 'component' },
    'about/jobs': { id: 'about/jobs', title: 'Jobs', type: 'component' },
    'about/press': { id: 'about/press', title: 'Press', type: 'particle', particle: 'custom' },
    'about/team/a': { id: 'about/team/a', title: 'A', type: 'component' },
    'about/team/b': { id: 'about/team/b', title: 'B', type: 'component' },
    'about/team/c': { id: 'about/team/c', title: 'C', type: 'component' }
});

export const settings = () => ({ settings: { title: 'Main Menu' } });

const attr = (value) => JSON.stringify(value).replace(/&/g, '&amp;').replace(/"/g, '&quot;');

const item = (path, level, extra = '', content = '') => `
    <li data-mm-id="${path}" data-mm-level="${level}" ${extra}>
        <a class="menu-item" data-genesis-ajaxify href="/menu/${path}"><span class="menu-item-title">${path}</span></a>
        ${content}
        <a class="config-cog" href="/admin/menu/edit/${path}"><i class="fa fa-cog"></i></a>
    </li>`;

const removable = (path, level, type = 'particle') => `
    <li data-mm-id="${path}" data-mm-level="${level}" class="g-menu-removable g-menu-item-${type}" data-mm-original-type="${type}">
        <span class="menu-item"><span class="menu-item-title">${path}</span></span>
        <button type="button" class="menu-item-remove" data-lm-nodrag data-mm-item-remove><i class="fa fa-times" data-lm-nodrag></i></button>
        <a class="config-cog" href="/admin/menu/particle"><i class="fa fa-cog"></i></a>
    </li>`;

const column = (index, base, level, children, width = 50) => `
    <div class="col" data-mm-id="list-${index}" style="flex: 0 0 ${width}%; width: ${width}%">
        <div class="submenu-column">
            <div class="submenu-level">Level ${level}</div>
            <ul class="submenu-items" data-mm-base="${base}" data-mm-base-level="${level}">
                ${children}
                <li class="submenu-add-slot" data-lm-nodrag><button type="button" data-mm-submenu-add data-lm-nodrag>+</button></li>
            </ul>
            <span class="submenu-reorder"><i class="fa fa-arrows-h"></i></span>
        </div>
        <div class="submenu-ratio"><span class="percentage"><input type="text" class="column-pc" value="${width}" min="5" max="95">%</span></div>
    </div>`;

export const picker = () => `
    <div class="genesis-mm-particles-picker">
        <ul class="g-menu-addblock">
            <li data-mm-blocktype="module" data-mm-id="__module"><span class="menu-item"><span class="title">Module</span></span><a class="config-cog" href="/admin/menu/select/module"><i class="fa fa-cog"></i></a></li>
            <li data-mm-blocktype="particle" data-mm-id="__particle"><span class="menu-item"><span class="title">Particle</span></span><a class="config-cog" href="/admin/menu/select/particle"><i class="fa fa-cog"></i></a></li>
        </ul>
    </div>`;

export const menuEditor = ({ level3 = false } = {}) => `
    <div data-genesis-container>
    <form method="post" action="/admin/menu" data-mm-container>
        <button type="submit" class="button button-primary button-save" data-save="Menu">Save</button>
        ${picker()}
        <div id="menu-editor" data-menu-ordering="${attr(ordering())}" data-menu-items="${attr(items())}" data-menu-settings="${attr(settings())}">
            <section class="menu-selector-bar" role="navigation">
                <ul class="row g-toplevel menu-selector" data-mm-id="" data-mm-base="" data-mm-base-level="1">
                    ${item('home', 1, 'class="col-auto"')}
                    ${item('about', 1, 'class="col-auto active"')}
                    ${removable('extra-1', 1).replace('class="g-menu-removable', 'class="col-auto g-menu-removable')}
                    <li class="col-auto menu-root-dropzone" data-lm-nodrag><button type="button" data-mm-root-dropzone data-lm-nodrag>+</button></li>
                </ul>
                <a class="global-menu-settings" href="/admin/menu/edit"><i class="fa fa-cog"></i></a>
            </section>
            <div class="column-container" data-genesis-menu-columns>
                <section class="row submenu-selector">
                    ${level3
                        ? column(0, 'about/team', 3, item('about/team/a', 3) + item('about/team/b', 3) + item('about/team/c', 3), 100)
                        : column(0, 'about', 2, item('about/team', 2) + item('about/jobs', 2)) + column(1, 'about', 2, removable('about/press', 2))}
                </section>
                <span class="fa fa-plus add-column" aria-hidden="true"></span>
            </div>
        </div>
    </form>
    </div>`;
