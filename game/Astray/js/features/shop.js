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
    ballMesh.material.map = THREE.ImageUtils.loadTexture(found['balls/' + currentBall().id] || ballTexture(currentBall()));
    ballMesh.material.needsUpdate = true;
}

