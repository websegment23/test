function bestKey() {
    return 'astrayBest' + (game == 'race' ? '' : game) + (difficulty == 'normal' ? '' : difficulty) + levelNumber();
}

function addDoor() {
    door = null;
    if (game != 'treasure' || !total) return;
    var def = new b2BodyDef(), fix = new b2FixtureDef();
    def.position.Set(mazeDimension - 1, mazeDimension - 2);
    fix.shape = new b2PolygonShape();
    fix.shape.SetAsBox(0.5, 0.5);
    var body = wWorld.CreateBody(def);
    body.CreateFixture(fix);
    var mesh = new THREE.Mesh(new THREE.CubeGeometry(1, 1, 0.9),
                              new THREE.MeshPhongMaterial({color: 0xcc2222}));
    mesh.position.set(mazeDimension - 1, mazeDimension - 2, 0.45);
    scene.add(mesh);
    door = { body: body, mesh: mesh };
}

function openDoor() {
    if (!door) return;
    wWorld.DestroyBody(door.body);
    scene.remove(door.mesh);
    door = null;
    beep(660, 0.3);
}

function finish(seconds) {
    store('astrayWins', wins() + 1);
    var got = total - coins.length, result = seconds, text = 'Уровень пройден!';
    if (game == 'stars') {
        result = Math.max(0, seconds - got * 3);
        var par = mazeDimension * mazeDimension / 6 * MODES[difficulty].par;
        text = '★ Выход найден\n' +
               (result <= par ? '★' : '☆') + ' Время ' + result.toFixed(1) + ' из ' + par.toFixed(0) + ' с\n' +
               (coins.length ? '☆' : '★') + ' Монеты ' + got + ' из ' + total;
    } else {
        text += '\nВремя ' + result.toFixed(1) + ' с';
    }
    var best = Number(store(bestKey()));
    if (!best || result < best) store(bestKey(), result.toFixed(1));
    $('#resultText').text(text);
    $('#result').show();
    beep(523, 0.15);
    setTimeout(function () { beep(784, 0.3); }, 160);
    gameState = 'done';
}
