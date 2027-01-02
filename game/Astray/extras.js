var paused = true;

var BALLS = [
    { id: 'classic', name: 'Обычный', price: 0 },
    { id: 'planet', name: 'Планета', price: 5, colors: ['#1e5fbf', '#3fae4a'] },
    { id: 'melon', name: 'Арбуз', price: 10, colors: ['#2e8b3a', '#0f4d1c'] }
];

function ballTexture(ball) {
    if (!ball.colors) return TEXTURES.ball;
    var c = document.createElement('canvas'), x = c.getContext('2d');
    c.width = c.height = 256;
    x.fillStyle = ball.colors[0];
    x.fillRect(0, 0, 256, 256);
    x.fillStyle = ball.colors[1];
    for (var i = 0; i < 8; i++) {
        if (ball.id == 'melon') x.fillRect(i * 32, 0, 12, 256);
        else {
            x.beginPath();
            x.arc((i * 97) % 256, 40 + (i * 61) % 180, 18 + (i % 3) * 9, 0, 7);
            x.fill();
        }
    }
    return c.toDataURL();
}

function currentBall() {
    var id = store('astrayBall');
    return BALLS.filter(function (b) { return b.id == id; })[0] || BALLS[0];
}

function applyBall() {
    ballMesh.material.map = THREE.ImageUtils.loadTexture(ballTexture(currentBall()));
    ballMesh.material.needsUpdate = true;
}

function renderMenu() {
    var owned = (store('astrayOwned') || 'classic').split(',');
    var money = Number(store('astrayCoins')) || 0;
    $('#choices').empty();
    function row(title) { return $('<div class="row">').append($('<p>').text(title)).appendTo('#choices'); }
    function button(box, text, active, click) {
        return $('<button>').text(text).toggleClass('active', active).appendTo(box).click(function () {
            click();
            this.blur();
            renderMenu();
        });
    }
    $.each([['#game', 'Режим'], ['#mode', 'Сложность']], function (_, item) {
        var box = row(item[1]);
        $(item[0] + ' option').each(function () {
            var value = this.value, active = $(item[0]).val() == value;
            button(box, $(this).text(), active, function () {
                if (!active) $(item[0]).val(value).change();
            });
        });
    });
    themeRow(row, button);
    var shop = row('Шарики (монет: ' + money + ')');
    $.each(BALLS, function (_, ball) {
        var have = owned.indexOf(ball.id) >= 0;
        button(shop, ball.name + (have ? '' : ' · ' + ball.price), currentBall() == ball, function () {
            if (!have) {
                store('astrayCoins', money - ball.price);
                store('astrayOwned', owned.concat(ball.id).join(','));
                showCoins();
            }
            store('astrayBall', ball.id);
            applyBall();
        }).prop('disabled', !have && money < ball.price);
    });
}

function setPaused(value) {
    paused = value;
    touchAxis = [0, 0];
    touch = null;
    $('#stick').hide();
    if (paused) renderMenu();
    $('#menu').toggle(paused);
}

$(function () { setTimeout(function () {
    $('#menu').append($('#restart'));
    $('#play').click(function () { setPaused(false); this.blur(); });
    $('#pause').click(function () { setPaused(true); this.blur(); });
    $(document).keydown(function (e) { if (e.keyCode == 27) setPaused(!paused); });
    document.addEventListener('visibilitychange', function () { if (document.hidden) setPaused(true); });

    // Джойстик под пальцем
    var canvas = renderer.domElement;
    canvas.addEventListener('pointerdown', function (e) {
        $('#stick').css({ left: e.clientX - 50, top: e.clientY - 50 }).show();
        $('#knob').css({ left: 30, top: 30 });
    });
    canvas.addEventListener('pointermove', function () {
        if (touch) $('#knob').css({ left: 30 + touchAxis[0] * 40, top: 30 - touchAxis[1] * 40 });
    });
    $(canvas).on('pointerup pointercancel', function () { $('#stick').hide(); });

    setPaused(true);
}, 0); });
