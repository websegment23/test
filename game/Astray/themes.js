// wins: сколько раз нужно пройти уровень, чтобы открыть тему
var THEMES = [
    { id: 'brick', name: 'Замок', wins: 0 },
    { id: 'bush', name: 'Кусты', wins: 3, wall: ['#1f5a1f', '#2f7d2a', '#4a9c35', '#6fbf4a'], floor: ['#6b4f2a', '#7d5f35', '#8c7044'] },
    { id: 'ice', name: 'Лёд', wins: 10, wall: ['#5b9bd5', '#8ec5ee', '#c6e6fb', '#ffffff'], floor: ['#a9c9dd', '#bfdbea', '#d5e9f3'] }
];

// рисуем текстуру из случайных кружков (листья, снег, земля)
function paint(colors) {
    var c = document.createElement('canvas'), x = c.getContext('2d');
    c.width = c.height = 256;
    x.fillStyle = colors[0];
    x.fillRect(0, 0, 256, 256);
    for (var i = 0; i < 900; i++) {
        x.fillStyle = colors[1 + i % (colors.length - 1)];
        x.beginPath();
        x.ellipse(Math.random() * 256, Math.random() * 256, 10, 5, Math.random() * 3, 0, 7);
        x.fill();
    }
    return c.toDataURL();
}

function wins() { return Number(store('astrayWins')) || 0; }

function currentTheme() {
    var id = store('astrayTheme');
    return THEMES.filter(function (t) { return t.id == id && wins() >= t.wins; })[0] || THEMES[0];
}

function applyTheme() {
    var theme = currentTheme();
    var wall = THREE.ImageUtils.loadTexture(theme.wall ? paint(theme.wall) : TEXTURES.brick);
    var floor = THREE.ImageUtils.loadTexture(theme.floor ? paint(theme.floor) : TEXTURES.concrete);
    floor.wrapS = floor.wrapT = THREE.RepeatWrapping;
    floor.repeat.set(mazeDimension * 5, mazeDimension * 5);
    mazeMesh.material.map = wall;
    planeMesh.material.map = floor;
    if (theme.wall) mazeMesh.material.color.setHex(0xffffff);
    mazeMesh.material.needsUpdate = planeMesh.material.needsUpdate = true;
}

function themeRow(row, button) {
    var box = row('Лабиринт (пройдено уровней: ' + wins() + ')');
    $.each(THEMES, function (_, t) {
        var open = wins() >= t.wins;
        button(box, t.name + (open ? '' : ' · пройдите ' + t.wins), currentTheme() == t, function () {
            store('astrayTheme', t.id);
            $('#game').change(); // перестроить уровень с новой темой
        }).prop('disabled', !open);
    });
}
