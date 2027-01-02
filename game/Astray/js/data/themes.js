// wins: сколько раз нужно пройти уровень, чтобы открыть тему
var THEMES = [
    { id: 'brick', name: 'Замок', wins: 0 },
    { id: 'bush', name: 'Кусты', wins: 3, wall: ['#1f5a1f', '#2f7d2a', '#4a9c35', '#6fbf4a'], floor: ['#6b4f2a', '#7d5f35', '#8c7044'] },
    { id: 'ice', name: 'Лёд', wins: 10, wall: ['#5b9bd5', '#8ec5ee', '#c6e6fb', '#ffffff'], floor: ['#a9c9dd', '#bfdbea', '#d5e9f3'] },
    { id: 'custom1', name: 'Моя тема 1', wins: 0 },
    { id: 'custom2', name: 'Моя тема 2', wins: 0 }
];
