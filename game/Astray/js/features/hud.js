function showHud(seconds) {
    var best = store(bestKey());
    $('#level').text('Уровень ' + levelNumber() + ' · ' + seconds.toFixed(1) + ' с' +
                     (best ? ' · рекорд ' + best + ' с' : ''));
}

function drawMap() {
    $('#map').toggle(MODES[difficulty].map);
    var c = document.getElementById('map'), ctx = c.getContext('2d');
    var k = c.width / mazeDimension;
    function dot(x, y, color) {
        ctx.fillStyle = color;
        ctx.fillRect(x * k, (mazeDimension - 1 - y) * k, Math.ceil(k), Math.ceil(k));
    }
    ctx.clearRect(0, 0, c.width, c.height);
    for (var i = 0; i < mazeDimension; i++)
        for (var j = 0; j < mazeDimension; j++)
            dot(i, j, maze[i][j] ? '#777' : '#111');
    coins.forEach(function (coin) { dot(coin.position.x, coin.position.y, '#a80'); });
    dot(mazeDimension - 1, mazeDimension - 2, '#3f3');
    dot(Math.round(ballMesh.position.x), Math.round(ballMesh.position.y), '#fc0');
}
