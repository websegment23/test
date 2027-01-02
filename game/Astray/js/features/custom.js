// Свои текстуры из assets/textures
var found = {};

// приводим картинку к 512x512: старый Three.js не повторяет другие размеры
function toSquare(img) {
    var c = document.createElement('canvas');
    c.width = c.height = 512;
    c.getContext('2d').drawImage(img, 0, 0, 512, 512);
    return c.toDataURL();
}

function loadCustom() {
    var keys = ['balls/classic', 'balls/planet', 'balls/melon'];
    $.each(['castle', 'bush', 'ice', 'custom1', 'custom2'], function (_, d) {
        keys.push(d + '/wall', d + '/floor');
    });
    $.each(keys, function (_, key) {
        if (CUSTOM_DATA[key]) found[key] = CUSTOM_DATA[key];
        // с компьютера (file://) картинки из папок читать нельзя
        else if (location.protocol != 'file:') tryLoad(key, ['png', 'jpg']);
    });
}

function tryLoad(key, types) {
    if (!types.length) return;
    var img = new Image();
    img.onload = function () {
        found[key] = toSquare(img);
        if (typeof ballMesh != 'undefined' && ballMesh) { applyTheme(); applyBall(); }
    };
    img.onerror = function () { tryLoad(key, types.slice(1)); };
    img.src = 'assets/textures/' + key + '.' + types[0];
}

loadCustom();
