
            var camera         = undefined, 
                scene          = undefined, 
                renderer       = undefined, 
                light          = undefined,
                mouseX         = undefined, 
                mouseY         = undefined,
                maze           = undefined, 
                mazeMesh       = undefined,
                mazeDimension  = loadSize(),
                startTime      = 0,
                touch          = null,
                touchAxis      = [0, 0],
                planeMesh      = undefined,
                ballMesh       = undefined,
                ballRadius     = 0.25,
                keyAxis        = [0, 0],
                ironTexture    = THREE.ImageUtils.loadTexture(TEXTURES.ball),
                planeTexture   = THREE.ImageUtils.loadTexture(TEXTURES.concrete),
                brickTexture   = THREE.ImageUtils.loadTexture(TEXTURES.brick),
                gameState      = undefined,

            // Box2D shortcuts
                b2World        = Box2D.Dynamics.b2World,
                b2FixtureDef   = Box2D.Dynamics.b2FixtureDef,
                b2BodyDef      = Box2D.Dynamics.b2BodyDef,
                b2Body		   = Box2D.Dynamics.b2Body,
                b2CircleShape  = Box2D.Collision.Shapes.b2CircleShape,
                b2PolygonShape = Box2D.Collision.Shapes.b2PolygonShape,
                b2Settings     = Box2D.Common.b2Settings,
                b2Vec2         = Box2D.Common.Math.b2Vec2,

            // Box2D world variables 
                wWorld         = undefined,
                wBall          = undefined;

            

            var coins = [], audio = null;

            // height: высота камеры (обзор), par: множитель времени на звёзды
            var MODES = {
                easy:   { height: 6, par: 1.5, map: true },
                normal: { height: 5, par: 1,   map: true },
                hard:   { height: 4, par: 1,   map: false }
            };
            var difficulty = MODES[store('astrayMode')] ? store('astrayMode') : 'normal';

            var GAMES = ['stars', 'race', 'treasure'];
            var game = GAMES.indexOf(store('astrayGame')) >= 0 ? store('astrayGame') : 'stars';
            var total = 0, door = null, sameMaze = false;

            
            

            

            var lastFrame = 0;

            function gameLoop() {
                var now = Date.now();
                if (paused) startTime += now - lastFrame;
                lastFrame = now;
            
                switch(gameState) {
                
                    case 'initialize':
                        if (!sameMaze) maze = generateSquareMaze(mazeDimension);
                        sameMaze = false;
                        $('#result').hide();
                        maze[mazeDimension-1][mazeDimension-2] = false;
                        createPhysicsWorld();
                        createRenderWorld();
                        camera.position.set(1, 1, MODES[difficulty].height);
                        light.position.set(1, 1, 1.3);
                        light.intensity = 0;
                        store('astraySize', mazeDimension);
                        mazeMesh.material.color.setHex([0xffffff, 0x99bbff, 0x99ff99, 0xffaa88, 0xdd99ff][(levelNumber() - 1) % 5]);
                        applyTheme();
                        coins = [];
                        if (game != 'race') addCoins();
                        total = coins.length;
                        addDoor();
                        showCoins();
                        showHud(0);
                        drawMap();
                        gameState = 'fade in';
                        break;
                        
                    case 'fade in':
                        light.intensity += 0.1 * (1.0 - light.intensity);
                        renderer.render(scene, camera);
                        if (Math.abs(light.intensity - 1.0) < 0.05) {
                            light.intensity = 1.0;
                            gameState = 'play';
                            startTime = Date.now();
                        }
                        break;

                    case 'play':
                        if (paused) { renderer.render(scene, camera); break; }
                        updatePhysicsWorld();
                        updateRenderWorld();
                        renderer.render(scene, camera);

                        var seconds = (Date.now() - startTime) / 1000;
                        showHud(seconds);
                        collectCoins();
                        drawMap();

                        // Check for victory.
                        var mazeX = Math.floor(ballMesh.position.x + 0.5);
                        var mazeY = Math.floor(ballMesh.position.y + 0.5);
                        if (mazeX == mazeDimension && mazeY == mazeDimension - 2) { 
                            finish(seconds);
                        }
                        break;
                
                    case 'fade out':
                        updatePhysicsWorld();
                        updateRenderWorld();
                        light.intensity += 0.1 * (0.0 - light.intensity);
                        renderer.render(scene, camera);
                        if (Math.abs(light.intensity - 0.0) < 0.1) {
                            light.intensity = 0.0;
                            renderer.render(scene, camera);
                            gameState = 'initialize'
                        }
                        break;
                        
                }
            
                requestAnimationFrame(gameLoop);

            }

            

            function onMoveKey(axis) {
                keyAxis = axis.slice(0);
            }

            
            jQuery.fn.centerv = function () {
                wh = window.innerHeight;
                h = this.outerHeight();
                this.css("position", "absolute");
                this.css("top", Math.max(0, (wh - h)/2) + "px");
                return this;
            }            

            
            jQuery.fn.centerh = function () {
                ww = window.innerWidth;
                w = this.outerWidth();
                this.css("position", "absolute");
                this.css("left", Math.max(0, (ww - w)/2) + "px");
                return this;
            }            

            
            jQuery.fn.center = function () {
                this.centerv();
                this.centerh();
                return this;
            }            

            
            $(document).ready(function() {

                // Prepare the instructions.
                $('#instructions').center();
                $('#instructions').hide();
                KeyboardJS.bind.key('i', function(){$('#instructions').show()}, 
                                         function(){$('#instructions').hide()});
    
                // Create the renderer.
                renderer = new THREE.WebGLRenderer();
                renderer.setSize(window.innerWidth, window.innerHeight);
                document.body.appendChild(renderer.domElement);

                // Bind keyboard and resize events.
                KeyboardJS.bind.axis('left', 'right', 'down', 'up', onMoveKey);
                KeyboardJS.bind.axis('h', 'l', 'j', 'k', onMoveKey);
                $(window).resize(onResize);
                

                function initAudio() {
                    var A = window.AudioContext || window.webkitAudioContext;
                    if (!audio && A) audio = new A();
                    if (audio) audio.resume();
                }
                document.addEventListener('pointerup', initAudio);
                document.addEventListener('keydown', initAudio);

                // Finger control: drag from the touch point
                var c = renderer.domElement;
                c.style.touchAction = 'none';
                c.addEventListener('pointerdown', function (e) {
                    touch = { x: e.clientX, y: e.clientY };
                    c.setPointerCapture(e.pointerId);
                });
                c.addEventListener('pointermove', function (e) {
                    if (!touch) return;
                    var dx = (e.clientX - touch.x) / 50, dy = (touch.y - e.clientY) / 50;
                    var len = Math.max(1, Math.sqrt(dx * dx + dy * dy));
                    touchAxis = [dx / len, dy / len];
                });
                function release() { touch = null; touchAxis = [0, 0]; }
                c.addEventListener('pointerup', release);
                c.addEventListener('pointercancel', release);

                $('#mode').val(difficulty).change(function () {
                    difficulty = this.value;
                    store('astrayMode', difficulty);
                    gameState = 'initialize';
                    this.blur();
                });

                $('#game').val(game).change(function () {
                    game = this.value;
                    store('astrayGame', game);
                    gameState = 'initialize';
                    this.blur();
                });
                $('#again').click(function () { sameMaze = true; gameState = 'initialize'; this.blur(); });
                $('#next').click(function () {
                    mazeDimension += 2;
                    $('#result').hide();
                    gameState = 'fade out';
                    this.blur();
                });

                $('#restart').click(function () {
                    mazeDimension = 11;
                    gameState = 'initialize';
                });

                // Set the initial game state.
                gameState = 'initialize';
                
                // Start the game loop.
                requestAnimationFrame(gameLoop);

            })
            
            

        