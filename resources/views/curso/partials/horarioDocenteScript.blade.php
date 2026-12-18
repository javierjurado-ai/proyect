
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

    // Pantalla "Agregar docentes": lista de personas y ventana emergente con el formulario.
    // El horario del docente va FECHA A FECHA (filas): qué sesiones del curso da y con qué horas.
    function docentesCurso(cfg) {
        const DIAS = { 1: 'LUNES', 2: 'MARTES', 3: 'MIERCOLES', 4: 'JUEVES', 5: 'VIERNES', 6: 'SABADO', 7: 'DOMINGO' };
        const CORTO = { 1: 'Lun', 2: 'Mar', 3: 'Mié', 4: 'Jue', 5: 'Vie', 6: 'Sáb', 7: 'Dom' };
        const tramosDe = (f) => [[f.h1, f.f1], [f.h2, f.f2]].filter(([a, b]) => a || b);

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
            filas: [],       // [{ fecha, dow, curso: [[ini, fin]…], clase, h1, f1, h2, f2 }]
            aplicar: { ini: '', fin: '' },
            requeridos: [
                'empresa_id', 'catagoria', 'tipo_contrato', 'convenio', 'IBAN',
                'numero_horas', 'fecha_inicio', 'fecha_fin',
                'sesiones', 'horario_dias', 'horario_inicio', 'horario_fin'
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
                this.filas = this.sesionesCurso.map(s => ({
                    fecha: s.fecha, dow: s.dow, curso: s.tramos, clase: true,
                    h1: s.tramos[0]?.[0] ?? '', f1: s.tramos[0]?.[1] ?? '',
                    h2: s.tramos[1]?.[0] ?? '', f2: s.tramos[1]?.[1] ?? '',
                }));
                this.aplicar = { ini: this.horarioCurso.ini ?? '', fin: this.horarioCurso.fin ?? '' };
                this.abierto = true;
                this.$nextTick(() => this.leerFechas());
            },
            cerrar() {
                this.abierto = false;
                this.pendiente = null;
                this.error = '';
            },

            /* ---------- Horario fecha a fecha ---------- */

            // Fechas del docente (campos del formulario): las sesiones de fuera no cuentan
            leerFechas() {
                const f = this.$refs.mform;
                this.desde = f?.querySelector('[name="fecha_inicio"]')?.value || '';
                this.hasta = f?.querySelector('[name="fecha_fin"]')?.value || '';
            },
            fueraDeFechas(f) {
                return (this.desde && f.fecha < this.desde) || (this.hasta && f.fecha > this.hasta);
            },
            fechaLarga(f) { return CORTO[f.dow] + ' ' + this.fechaCorta(f.fecha); },
            textoTramos(tramos) { return tramos.map(([a, b]) => a + '–' + b).join(' y '); },

            // Lo que está mal en una fila marcada (o '' si nada)
            errorFila(f) {
                if (!f.clase || this.fueraDeFechas(f)) return '';
                const tramos = tramosDe(f);
                if (!f.h1 || !f.f1) return 'Falta el tramo 1';
                for (const [a, b] of tramos) {
                    if (!a || !b) return 'Tramo 2 incompleto';
                    if (a >= b) return 'Fin antes que inicio';
                    if (!f.curso.some(([x, y]) => x <= a && b <= y)) return 'Fuera del horario del curso';
                }
                if (tramos.length === 2 && tramos[0][0] < tramos[1][1] && tramos[1][0] < tramos[0][1]) return 'Los tramos se pisan';
                return '';
            },
            choquesFila(f) { return this.choques.filter(c => c.fecha === f.fecha); },
            estadoFila(f) {
                if (this.fueraDeFechas(f)) return { texto: 'Fuera de sus fechas', clase: 'text-slate-400' };
                if (!f.clase) return { texto: 'No la da', clase: 'text-slate-400' };
                const error = this.errorFila(f);
                if (error) return { texto: error, clase: 'text-red-700' };
                const choques = this.choquesFila(f);
                if (choques.length) {
                    return { texto: 'Choca con ' + choques.map(c => c.curso + ' (' + c.ini + '–' + c.fin + ')').join(', '), clase: 'text-red-700' };
                }
                const otro = this.ocupadasPendiente.some(o => o.fecha === f.fecha);
                return otro ? { texto: 'Libre (da otro curso ese día)', clase: 'text-emerald-700' } : { texto: 'Libre', clase: 'text-emerald-700' };
            },

            // Sesiones que da (sustituye al cálculo semanal de horarioDocente): solo filas marcadas y correctas
            get sesionesDocente() {
                const out = [];
                for (const f of this.filas) {
                    if (!f.clase || this.fueraDeFechas(f) || this.errorFila(f)) continue;
                    for (const [ini, fin] of tramosDe(f)) out.push({ fecha: f.fecha, dow: f.dow, ini, fin });
                }
                return out;
            },
            get sesionesJson() {
                const porFecha = {};
                for (const s of this.sesionesDocente) (porFecha[s.fecha] ??= []).push([s.ini, s.fin]);
                return Object.keys(porFecha).length
                    ? JSON.stringify(Object.entries(porFecha).map(([fecha, tramos]) => ({ fecha, tramos })))
                    : '';
            },
            // Resumen por día de la semana para docente_calendario (días, primera hora y última)
            get resumenSemana() {
                const s = this.sesionesDocente;
                if (!s.length) return { dias: '', ini: '', fin: '' };
                const dias = [...new Set(s.map(x => x.dow))].sort((a, b) => a - b).map(d => DIAS[d]).join(',');
                return {
                    dias,
                    ini: s.reduce((m, x) => x.ini < m ? x.ini : m, s[0].ini),
                    fin: s.reduce((m, x) => x.fin > m ? x.fin : m, s[0].fin),
                };
            },
            get resumenHoras() {
                return 'Con este horario: ' + this.sesionesCount + ' sesiones, ' + this.horasCalculadas + ' h.';
            },

            // Atajos
            get diasConClase() { return [...new Set(this.filas.map(f => f.dow))].sort((a, b) => a - b); },
            estadoDia(d) {
                const delDia = this.filas.filter(f => f.dow === d && !this.fueraDeFechas(f));
                const marcadas = delDia.filter(f => f.clase).length;
                return marcadas === 0 ? 'nada' : (marcadas === delDia.length ? 'todo' : 'parte');
            },
            claseDia(d) {
                return {
                    todo: 'border-marca-800 bg-marca-800 text-white',
                    parte: 'border-marca-800 bg-marca-100 text-marca-900',
                    nada: 'border-slate-300 bg-white text-slate-600 hover:bg-stone-50',
                }[this.estadoDia(d)];
            },
            cambiarDiaFilas(d) {
                const marcar = this.estadoDia(d) !== 'todo';
                this.filas.filter(f => f.dow === d && !this.fueraDeFechas(f)).forEach(f => f.clase = marcar);
            },
            marcarTodas(marcar) {
                this.filas.filter(f => !this.fueraDeFechas(f)).forEach(f => f.clase = marcar);
            },
            horarioDelCurso() {
                this.filas.forEach(f => Object.assign(f, {
                    h1: f.curso[0]?.[0] ?? '', f1: f.curso[0]?.[1] ?? '',
                    h2: f.curso[1]?.[0] ?? '', f2: f.curso[1]?.[1] ?? '',
                }));
            },
            aplicarHoras() {
                const { ini, fin } = this.aplicar;
                if (!ini || !fin || ini >= fin) {
                    this.error = 'Para poner un horario en las marcadas, la hora de fin tiene que ser posterior a la de inicio.';
                    return;
                }
                this.error = '';
                this.filas.filter(f => f.clase && !this.fueraDeFechas(f))
                    .forEach(f => Object.assign(f, { h1: ini, f1: fin, h2: '', f2: '' }));
            },

            // Misma comprobación que App\Rules\Iban, para avisar antes de enviar
            ibanCorrecto(valor) {
                const iban = valor.replace(/[\s-]+/g, '').toUpperCase();
                if (!/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/.test(iban)) return false;
                if (iban.startsWith('ES') && !/^ES\d{22}$/.test(iban)) return false;
                const cifras = (iban.slice(4) + iban.slice(0, 4)).replace(/[A-Z]/g, l => l.charCodeAt(0) - 55);
                return [...cifras].reduce((resto, c) => (resto * 10 + Number(c)) % 97, 0) === 1;
            },
            confirmar() {
                this.leerFechas();
                const malas = this.filas.filter(f => this.errorFila(f));
                if (malas.length) {
                    this.error = 'Revisa las horas de: ' + malas.slice(0, 4).map(f => this.fechaLarga(f)).join(', ')
                        + (malas.length > 4 ? ' y ' + (malas.length - 4) + ' más' : '') + '.';
                    return;
                }
                if (!this.sesionesDocente.length) {
                    this.error = 'Marca al menos una sesión que dé el docente.';
                    return;
                }
                const datos = Object.fromEntries(new FormData(this.$refs.mform));
                delete datos.curso_id;
                delete datos._token;
                const faltan = this.requeridos.filter(c => !datos[c]);
                if (faltan.length) {
                    this.error = 'Completa todos los campos obligatorios antes de agregar al docente.';
                    return;
                }
                if (!this.ibanCorrecto(datos.IBAN)) {
                    this.error = 'El IBAN no es correcto. Revisa los números.';
                    return;
                }
                if (this.choques.length) {
                    this.error = 'El horario choca con otro curso del docente. Desmarca esas sesiones o cambia sus horas.';
                    return;
                }
                this.elegidos.push({ ...this.pendiente, datos });
                this.cerrar();
            },
            quitar(p) { this.elegidos = this.elegidos.filter(e => e.id !== p.id); },
        });
    }
</script>
