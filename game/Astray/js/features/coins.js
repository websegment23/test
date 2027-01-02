function addCoins() {
    coins = [];
    var geometry = new THREE.SphereGeometry(0.13, 16, 8);
    var material = new THREE.MeshPhongMaterial({color: 0xffd700, emissive: 0x665500});
    for (var i = 1; i < mazeDimension - 1; i++)
        for (var j = 1; j < mazeDimension - 1; j++) {
            var walls = maze[i-1][j] + maze[i+1][j] + maze[i][j-1] + maze[i][j+1];
            if (!maze[i][j] && walls == 3 && (i > 1 || j > 1)) {
                var coin = new THREE.Mesh(geometry, material);
                coin.position.set(i, j, 0.25);
                scene.add(coin);
                coins.push(coin);
            }
        }
}

function collectCoins() {
    coins = coins.filter(function (coin) {
        var dx = coin.position.x - ballMesh.position.x, dy = coin.position.y - ballMesh.position.y;
        if (dx * dx + dy * dy > 0.16) return true;
        scene.remove(coin);
        store('astrayCoins', (Number(store('astrayCoins')) || 0) + 1);
        showCoins();
        beep(880, 0.1);
        if (coins.length == 1) openDoor();
        return false;
    });
}

function showCoins() { $('#coins').text('Монеты: ' + (Number(store('astrayCoins')) || 0)); }
