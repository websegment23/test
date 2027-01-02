function store(key, value) {
    try {
        if (value === undefined) return localStorage.getItem(key);
        localStorage.setItem(key, value);
    } catch (e) { return null; }
}

function loadSize() {
    var n = Number(store('astraySize'));
    return n >= 11 && n % 2 == 1 ? n : 11;
}

function levelNumber() { return (mazeDimension - 1) / 2 - 4; }
