{{--
    Horario del docente con su disponibilidad (partial curso.partials.horarioDocente), y el estado de la
    pantalla "Agregar docentes" (tablaDocente). La pantalla de modificar un contrato reutiliza horarioDocente().

    cfg viene de DisponibilidadDocenteService::datosVista():
      sesionesCurso: [{fecha, dow, tramos: [[ini, fin]]}]   sesiones de este curso (curso_calendario)
      horarioCurso:  {dias, ini, fin}                       horario que se propone al docente
      ocupadas:      {persona_id: [{fecha, dow, ini, fin, curso}]}  sus clases en otros cursos esas fechas
      estados:       {persona_id: {estado, texto, detalle}}  etiqueta de la lista con el horario propuesto
    Las horas van como "HH:MM" y los días como número ISO (1 = lunes … 7 = domingo).
    El cálculo de choques es el mismo que hace el servidor al guardar.
--}}
<script>
    // Copia propiedades con sus getters (el operador ... los convertiría en valores fijos)
    function mezclarAlpine(base, extra) {
        return Object.defineProperties(base, Object.getOwnPropertyDescriptors(extra));
    }

    /*
     * Lógica del horario y la disponibilidad, común a "Agregar docentes" y a "Modificar contrato".
     * La pantalla que lo usa tiene que tener: pendiente {id, nombre}, sesionesCurso, ocupadas {persona_id: […]},
     * horario {dias, ini, fin} y el formulario en $refs.mform. Opcionales: desde / hasta ("Y-m-d", solo cuentan
     * las sesiones entre esas fechas), horasPrevias (se suman al "Usar…") y campoHoras (campo que rellena "Usar…").
     */
    function horarioDocente() {
        const DIAS = { 1: 'LUNES', 2: 'MARTES', 3: 'MIERCOLES', 4: 'JUEVES', 5: 'VIERNES', 6: 'SABADO', 7: 'DOMINGO' };
        const INICIAL = { 1: 'L', 2: 'M', 3: 'X', 4: 'J', 5: 'V', 6: 'S', 7: 'D' };
        const NOMBRE = { 1: 'Lunes', 2: 'Martes', 3: 'Miércoles', 4: 'Jueves', 5: 'Viernes', 6: 'Sábado', 7: 'Domingo' };
        const aMin = (h) => { const [a, b] = h.split(':').map(Number); return a * 60 + b; };
        const aHora = (m) => String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0');
        const DIA_INI = 8 * 60, DIA_FIN = 22 * 60;   // franja que se enseña y en la que se buscan huecos

        // Huecos libres dentro de 08:00–22:00 que dejan unos bloques ocupados [{ini, fin}]
        const huecos = (bloques) => {
            const orden = bloques.map(b => [aMin(b.ini), aMin(b.fin)]).sort((x, y) => x[0] - y[0]);
            const libres = [];
            let desde = DIA_INI;
            for (const [a, b] of orden) {
                if (a > desde) libres.push([desde, Math.min(a, DIA_FIN)]);
                desde = Math.max(desde, b);
            }
            if (desde < DIA_FIN) libres.push([desde, DIA_FIN]);
            return libres.filter(([a, b]) => b > a);
        };
        const textoHuecos = (lista) => lista.length
            ? lista.map(([a, b]) => aHora(a) + '–' + aHora(b)).join(' · ')
            : 'ninguna';

        return {
            desde: '',
            hasta: '',
            horasPrevias: 0,
            campoHoras: 'numero_horas',

            diasCurso: [1, 2, 3, 4, 5, 6, 7],
            inicial: (d) => INICIAL[d],
            nombreDia: (d) => NOMBRE[d],
            fechaCorta: (f) => f ? f.slice(8, 10) + '/' + f.slice(5, 7) : '',
            tieneDia(d) { return this.horario.dias.includes(d); },
            cambiarDia(d) {
                this.horario.dias = this.tieneDia(d)
                    ? this.horario.dias.filter(x => x !== d)
                    : [...this.horario.dias, d].sort((a, b) => a - b);
            },
            get diasTexto() { return this.horario.dias.map(d => DIAS[d]).join(','); },
            get turno() { return this.horario.ini && this.horario.ini < '14:00' ? 'Mañana' : 'Tarde'; },

            // Clases de la persona en otros cursos durante este
            get ocupadasPendiente() {
                return this.pendiente ? (this.ocupadas[this.pendiente.id] ?? []) : [];
            },

            // Sesiones que daría: las del curso en sus días (y entre desde/hasta), recortadas a sus horas
            get sesionesDocente() {
                const { dias, ini, fin } = this.horario;
                if (!ini || !fin || ini >= fin) return [];
                const out = [];
                for (const s of this.sesionesCurso) {
                    if (!dias.includes(s.dow)) continue;
                    if (this.desde && s.fecha < this.desde) continue;
                    if (this.hasta && s.fecha > this.hasta) continue;
                    for (const [a, b] of s.tramos) {
                        const x = a > ini ? a : ini, y = b < fin ? b : fin;
                        if (x < y) out.push({ fecha: s.fecha, dow: s.dow, ini: x, fin: y });
                    }
                }
                return out;
            },

            // Clases de otros cursos que se pisan con las suyas (misma fecha y horas que se solapan)
            get choques() {
                const vistos = new Set(), out = [];
                for (const s of this.sesionesDocente) {
                    for (const o of this.ocupadasPendiente) {
                        const clave = o.fecha + o.ini + o.curso;
                        if (o.fecha === s.fecha && s.ini < o.fin && o.ini < s.fin && !vistos.has(clave)) {
                            vistos.add(clave);
                            out.push(o);
                        }
                    }
                }
                return out;
            },
            get textoChoques() {
                const lista = this.choques.slice(0, 4).map(c =>
                    NOMBRE[c.dow].toLowerCase() + ' ' + this.fechaCorta(c.fecha) + ' con ' + c.curso + ' (' + c.ini + '–' + c.fin + ')');
                const resto = this.choques.length - lista.length;
                return lista.join(', ') + (resto > 0 ? ' y ' + resto + ' más' : '');
            },

            get sesionesCount() { return new Set(this.sesionesDocente.map(s => s.fecha)).size; },
            get horasCalculadas() {
                const min = this.sesionesDocente.reduce((t, s) => t + aMin(s.fin) - aMin(s.ini), 0);
                return Math.round(min / 60 * 100) / 100;
            },
            get resumenHoras() {
                return 'Con este horario: ' + this.sesionesCount + ' sesiones, ' + this.horasCalculadas + ' h.';
            },
            usarHoras() {
                const campo = this.$refs.mform.querySelector('[name="' + this.campoHoras + '"]');
                if (!campo) return;
                campo.value = Math.round((this.horasPrevias + this.horasCalculadas) * 100) / 100;
                campo.dispatchEvent(new Event('input', { bubbles: true }));   // para que x-model se entere
            },

            // Horas libres de la persona que valen para todos los días elegidos
            get libresComunes() {
                if (!this.horario.dias.length) return 'elige al menos un día.';
                const bloques = this.ocupadasPendiente.filter(o => this.horario.dias.includes(o.dow));
                return textoHuecos(huecos(bloques));
            },
            libresDe(d) {
                return textoHuecos(huecos(this.ocupadasPendiente.filter(o => o.dow === d)));
            },

            // Bloques del calendario semanal de un día: ocupado (otros cursos), este curso y choque
            bloquesDe(d) {
                const unicos = (lista, clave) => [...new Map(lista.map(x => [clave(x), x])).values()];
                const ocupado = unicos(this.ocupadasPendiente.filter(o => o.dow === d), o => o.ini + o.fin + o.curso)
                    .map(o => ({ ...o, tipo: 'ocupado', texto: o.curso }));
                const choca = this.choques.some(c => c.dow === d);
                const propio = unicos(this.sesionesDocente.filter(s => s.dow === d), s => s.ini + s.fin)
                    .map(s => ({ ...s, tipo: choca ? 'choque' : 'propio', texto: choca ? 'Choque' : 'Este curso' }));
                return [...ocupado, ...propio];
            },
            estiloBloque(b) {
                const total = DIA_FIN - DIA_INI;
                const a = Math.max(aMin(b.ini), DIA_INI), z = Math.min(aMin(b.fin), DIA_FIN);
                return `top:${(a - DIA_INI) / total * 100}%;height:${Math.max(z - a, 15) / total * 100}%`;
            },
            claseBloque(b) {
                return {
                    ocupado: 'bg-stone-300 text-slate-800',
                    propio: 'bg-marca-800 text-white',
                    choque: 'bg-red-600 text-white',
                }[b.tipo];
            },
        };
    }

    // Pantalla "Agregar docentes": lista de personas y ventana emergente con el formulario
    function docentesCurso(cfg) {
        return mezclarAlpine(horarioDocente(), {
            personas: cfg.personas,
            sesionesCurso: cfg.sesionesCurso,
            horarioCurso: cfg.horarioCurso,
            ocupadas: cfg.ocupadas,
            estados: cfg.estados,

            elegidos: [], // [{ id, nombre, doc, datos: { campo: valor } }]
            buscar: '',
            soloLibres: false,
            abierto: false,
            pendiente: null, // persona cuyo formulario está abierto
            error: '',
            horario: { dias: [], ini: '', fin: '' },
            requeridos: [
                'empresa_id', 'catagoria', 'tipo_contrato', 'convenio', 'IBAN',
                'numero_horas', 'fecha_inicio', 'fecha_fin',
                'horario_dias', 'horario_inicio', 'horario_fin'
            ],

            get disponibles() {
                const q = this.buscar.toLowerCase();
                return this.personas.filter(p =>
                    !this.elegidos.some(e => e.id === p.id) &&
                    (!this.soloLibres || this.estadoDe(p.id).estado !== 'choca') &&
                    (p.nombre + ' ' + p.doc).toLowerCase().includes(q));
            },
            estadoDe(id) {
                return this.estados[id] ?? { estado: 'libre', texto: 'Libre', detalle: '' };
            },
            abrir(p) {
                this.pendiente = p;
                this.error = '';
                this.$refs.mform.reset();
                this.horario = { dias: [...this.horarioCurso.dias], ini: this.horarioCurso.ini, fin: this.horarioCurso.fin };
                this.abierto = true;
            },
            cerrar() {
                this.abierto = false;
                this.pendiente = null;
                this.error = '';
            },
            confirmar() {
                const datos = Object.fromEntries(new FormData(this.$refs.mform));
                delete datos.curso_id;
                delete datos._token;
                const faltan = this.requeridos.filter(c => !datos[c]);
                if (faltan.length) {
                    this.error = 'Completa todos los campos obligatorios antes de agregar al docente.';
                    return;
                }
                if (this.horario.ini >= this.horario.fin) {
                    this.error = 'La hora de fin del horario tiene que ser posterior a la de inicio.';
                    return;
                }
                if (this.choques.length) {
                    this.error = 'El horario choca con otro curso del docente. Cambia los días o las horas.';
                    return;
                }
                this.elegidos.push({ ...this.pendiente, datos });
                this.cerrar();
            },
            quitar(p) { this.elegidos = this.elegidos.filter(e => e.id !== p.id); },
        });
    }
</script>
