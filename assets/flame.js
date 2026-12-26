/**
 * Soft flame: coloured light that rises from the bottom of the widget while
 * the agent talks. Loaded only on sites that chose it, and by the Widget
 * settings page for its preview.
 *
 *   var f = window.smvaFlame.make(canvas, { colors, brand, height, strength });
 *   f.draw(seconds, level);   // level 0..1, the agent's voice
 *
 * make() returns null where the browser has no WebGL.
 */
(function () {
    'use strict';

    var VERTEX = 'attribute vec2 a;void main(){gl_Position=vec4(a,0.,1.);}';
    // R canvas pixels; W and K the size in panel widths, so the flames keep
    // their size on any canvas; H the height setting, S the strength.
    var FRAGMENT = [
        'precision highp float;uniform vec2 R;uniform float t,e,K,W,H,S;uniform vec3 c0,c1,c2,c3;',
        'float h(vec3 p){p=fract(p*.3183+.1);p*=17.;return fract(p.x*p.y*p.z*(p.x+p.y+p.z));}',
        'float n(vec3 x){vec3 i=floor(x),f=fract(x);f=f*f*f*(f*(f*6.-15.)+10.);vec2 o=vec2(0.,1.);',
        'return mix(mix(mix(h(i),h(i+o.yxx),f.x),mix(h(i+o.xyx),h(i+o.yyx),f.x),f.y),',
        'mix(mix(h(i+o.xxy),h(i+o.yxy),f.x),mix(h(i+o.xyy),h(i+o.yyy),f.x),f.y),f.z);}',
        'vec3 pal(float k){k=fract(k)*4.;float f=smoothstep(0.,1.,fract(k));',
        'return k<1.?mix(c0,c1,f):k<2.?mix(c1,c2,f):k<3.?mix(c2,c3,f):mix(c3,c0,f);}',
        'void main(){vec2 u=gl_FragCoord.xy/R;float x=u.x*W,y=u.y*K;',
        'float w=n(vec3(x*2.1,y*2.2-t*1.1,t*.3)),v=n(vec3(x*4.4+w*1.4,y*3.6-t*1.9,t*.45+7.));',
        'x+=(w-.5)*.55*y;float g=n(vec3(x*3.7,t*.6,3.));',
        'float l=(.17+.72*e)*(.22+1.35*g*g+.35*g)*(.7+.55*w+.25*v)*.645*H;',
        // Eases off near the top, so a tall flame is never cut by the edge.
        'l=l<.6?l:.6+.38*(1.-exp(-(l-.6)/.38));',
        'float f=1.-u.y/max(l,.02),a=pow(smoothstep(0.,1.05,f),1.25);',
        'float k=n(vec3(x*1.25+t*.1,y*1.1-t*.22,t*.13+2.));vec3 c=pal(x*.62+k*.55+t*.035);',
        'c=mix(c,vec3(1.),smoothstep(.35,1.,f)*smoothstep(.35,.75,v*.5+g*.6)*(.06+.26*e));',
        'a*=(.72+.28*e+.1*v)*S;',
        // A trace of noise hides the bands an 8-bit fade would show.
        'a=clamp(a+(h(vec3(gl_FragCoord.xy,1.))-.5)/90.*step(.004,a),0.,1.);',
        'gl_FragColor=vec4(clamp(c,0.,1.)*a,a);}'
    ].join('\n');

    var PALETTES = {
        multi: ['#3b5bff', '#a03cff', '#ff3d8b', '#ff9a3c'],
        warm:  ['#ff2d55', '#ff5a2c', '#ffa62b', '#ff3da0'],
        cool:  ['#0a84ff', '#14c8d4', '#3ddc97', '#5b6cff']
    };

    function rgb(hex) {
        var m = /^#?([0-9a-f]{6})$/i.exec(hex), v = parseInt(m ? m[1] : '2563eb', 16);
        return [(v >> 16) / 255, ((v >> 8) & 255) / 255, (v & 255) / 255];
    }

    /** The owner's colour with three neighbours, so one colour still moves. */
    function brandPalette(hex) {
        var c = rgb(hex), mx = Math.max.apply(0, c), mn = Math.min.apply(0, c), d = mx - mn, l = (mx + mn) / 2;
        var hue = !d ? 0 : mx === c[0] ? ((c[1] - c[2]) / d + 6) % 6 : mx === c[1] ? (c[2] - c[0]) / d + 2 : (c[0] - c[1]) / d + 4;
        // A grey or black brand colour stays grey: it has no hue to turn.
        var sat = d < 0.06 ? 0 : Math.max(0.65, d / (1 - Math.abs(2 * l - 1)));
        function hsl(deg, light) {
            var h = ((hue * 60 + deg) % 360 + 360) % 360, a = sat * Math.min(light, 1 - light);
            return [0, 8, 4].map(function (k) {
                var q = (k + h / 30) % 12;
                return light - a * Math.max(-1, Math.min(q - 3, 9 - q, 1));
            });
        }
        return [hsl(-8, 0.46), hsl(0, 0.56), hsl(24, 0.64), hsl(-26, 0.62)];
    }

    function make(canvas, opts) {
        var gl = null;
        try { gl = canvas.getContext('webgl', { alpha: true, premultipliedAlpha: true, antialias: false, powerPreference: 'low-power' }); } catch (e) { /* below */ }
        if (!gl) return null;

        function shader(type, source) {
            var s = gl.createShader(type);
            gl.shaderSource(s, source);
            gl.compileShader(s);
            return s;
        }
        var prog, at = {};
        function build() {
            prog = gl.createProgram();
            gl.attachShader(prog, shader(gl.VERTEX_SHADER, VERTEX));
            gl.attachShader(prog, shader(gl.FRAGMENT_SHADER, FRAGMENT));
            gl.bindAttribLocation(prog, 0, 'a');
            gl.linkProgram(prog);
            if (!gl.getProgramParameter(prog, gl.LINK_STATUS)) return false;
            gl.useProgram(prog);
            gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
            gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
            gl.enableVertexAttribArray(0);
            gl.vertexAttribPointer(0, 2, gl.FLOAT, false, 0, 0);
            ['R', 't', 'e', 'K', 'W', 'H', 'S', 'c0', 'c1', 'c2', 'c3'].forEach(function (k) { at[k] = gl.getUniformLocation(prog, k); });
            return true;
        }
        if (!build()) return null;
        // A phone may take the graphics chip away from a background tab.
        canvas.addEventListener('webglcontextlost', function (e) { e.preventDefault(); prog = null; });
        canvas.addEventListener('webglcontextrestored', build);

        var o = {}, colors, level = 0, time = 3 + Math.random() * 40;
        function set(next) {
            for (var k in next) o[k] = next[k];
            colors = PALETTES[o.colors] ? PALETTES[o.colors].map(rgb) : brandPalette(o.brand);
        }
        set(opts || {});

        return {
            set: set,
            draw: function (dt, voice) {
                if (!prog || !canvas.clientWidth) return;
                dt = Math.min(0.1, dt);
                // Quick to rise, slow to fall, whatever the frame rate.
                level += (voice - level) * (1 - Math.exp(-dt * (voice > level ? 11 : 3.2)));
                time += dt * (0.55 + level * 0.9);
                // Soft light needs few pixels: the browser stretches it.
                var w = Math.min(480, Math.round(canvas.clientWidth * 0.6));
                var hh = Math.max(2, Math.round(w * canvas.clientHeight / canvas.clientWidth));
                if (canvas.width !== w || canvas.height !== hh) { canvas.width = w; canvas.height = hh; }
                var strength = (o.strength || 70) / 100;
                gl.viewport(0, 0, w, hh);
                gl.uniform2f(at.R, w, hh);
                gl.uniform1f(at.t, time);
                gl.uniform1f(at.e, Math.min(1, level * (0.6 + 0.57 * strength)));
                gl.uniform1f(at.W, canvas.clientWidth / 360);
                gl.uniform1f(at.K, canvas.clientHeight / 360);
                gl.uniform1f(at.H, (o.height || 50) / 50);
                gl.uniform1f(at.S, Math.min(1.15, 0.35 + 0.93 * strength) * (o.dim || 1));
                for (var i = 0; i < 4; i++) gl.uniform3fv(at['c' + i], colors[i]);
                gl.clearColor(0, 0, 0, 0);
                gl.clear(gl.COLOR_BUFFER_BIT);
                gl.drawArrays(gl.TRIANGLES, 0, 3);
            }
        };
    }

    window.smvaFlame = { make: make };
})();
