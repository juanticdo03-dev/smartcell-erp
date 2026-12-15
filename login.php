<?php

session_start();

if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>

<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>SmartCell ERP — Acceso</title>

    <script src="https://cdn.tailwindcss.com"></script>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script src="https://unpkg.com/lucide@latest"></script>

    <link
        rel="stylesheet"
        href="assets/css/style.css?v=20261012-neotech10"
    >

</head>


<body
    class="
        login-stage
        min-h-screen
        flex
        items-center
        justify-center
        p-4
        relative
        overflow-hidden
        selection:bg-indigo-500
        selection:text-white
    "
>

    <div class="login-tech-grid"></div>


    <div
        class="
            absolute
            left-[7%]
            top-[12%]
            tech-orbit
            pointer-events-none
        "
    ></div>


    <div
        class="
            absolute
            right-[6%]
            bottom-[8%]
            tech-orbit
            pointer-events-none
            scale-75
            opacity-60
        "
    ></div>


    <main
        class="
            login-shell
            w-full
            max-w-5xl
            rounded-[28px]
            relative
            z-10
            grid
            grid-cols-1
            md:grid-cols-12
            overflow-hidden
        "
    >

        <section
            class="
                login-visual
                md:col-span-7
                p-8
                md:p-12
                border-b
                md:border-b-0
                md:border-r
                border-white/5
                relative
                flex
                flex-col
                justify-between
                min-h-[500px]
            "
        >

            <div>

                <div class="flex items-center gap-3 mb-10">

                    <div class="brand-mark">

                        <div class="brand-mark-core">
                            <i data-lucide="cpu" class="w-5 h-5"></i>
                        </div>

                        <span class="brand-status"></span>

                    </div>


                    <div>

                        <p class="text-white text-sm font-extrabold">
                            SmartCell ERP
                        </p>

                        <p class="text-[10px] text-slate-500">
                            Gestión tecnológica integral
                        </p>

                    </div>

                </div>


                <div class="max-w-xl">

                    <p
                        class="
                            text-[10px]
                            uppercase
                            tracking-[.2em]
                            font-bold
                            text-indigo-400
                            mb-3
                        "
                    >
                        Operación centralizada
                    </p>

                    <h1
                        class="
                            text-3xl
                            md:text-4xl
                            font-extrabold
                            text-white
                            tracking-tight
                            leading-tight
                        "
                    >
                        Ventas, inventario y soporte técnico
                        <span
                            class="
                                text-transparent
                                bg-clip-text
                                bg-gradient-to-r
                                from-indigo-400
                                via-violet-300
                                to-sky-400
                            "
                        >
                            en un solo sistema.
                        </span>
                    </h1>


                    <p
                        class="
                            text-sm
                            text-slate-400
                            mt-4
                            leading-7
                            max-w-lg
                        "
                    >
                        Controla productos, clientes, reparaciones,
                        técnicos y operaciones desde una plataforma
                        diseñada para el trabajo diario de SmartCell.
                    </p>

                </div>

            </div>


            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-10">

                <div class="login-feature rounded-2xl p-4">

                    <div class="text-indigo-400 mb-3">
                        <i data-lucide="smartphone" class="w-5 h-5"></i>
                    </div>

                    <p class="text-xs font-bold text-white">
                        Ventas
                    </p>

                    <p class="text-[10px] text-slate-500 mt-1">
                        Tickets, clientes y productos.
                    </p>

                </div>


                <div class="login-feature rounded-2xl p-4">

                    <div class="text-sky-400 mb-3">
                        <i data-lucide="laptop" class="w-5 h-5"></i>
                    </div>

                    <p class="text-xs font-bold text-white">
                        Reparaciones
                    </p>

                    <p class="text-[10px] text-slate-500 mt-1">
                        Recepción y seguimiento técnico.
                    </p>

                </div>


                <div class="login-feature rounded-2xl p-4">

                    <div class="text-emerald-400 mb-3">
                        <i data-lucide="boxes" class="w-5 h-5"></i>
                    </div>

                    <p class="text-xs font-bold text-white">
                        Inventario
                    </p>

                    <p class="text-[10px] text-slate-500 mt-1">
                        Stock, costos y movimientos.
                    </p>

                </div>

            </div>

        </section>


        <section
            class="
                md:col-span-5
                p-8
                md:p-11
                flex
                flex-col
                justify-center
                bg-black/15
            "
        >

            <div class="mb-8">

                <span
                    class="
                        inline-flex
                        items-center
                        gap-2
                        text-[10px]
                        font-bold
                        uppercase
                        tracking-[.16em]
                        text-emerald-400
                        mb-4
                    "
                >
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                    Sistema disponible
                </span>

                <h2 class="text-2xl font-extrabold text-white">
                    Iniciar sesión
                </h2>

                <p class="text-xs text-slate-500 mt-2">
                    Ingresa tus credenciales de SmartCell.
                </p>

            </div>


            <form id="loginForm" class="space-y-5">

                <div>

                    <label
                        class="
                            block
                            text-[10px]
                            font-bold
                            tracking-wider
                            text-slate-400
                            uppercase
                            mb-2
                        "
                    >
                        Correo electrónico
                    </label>

                    <div class="relative">

                        <div
                            class="
                                absolute
                                inset-y-0
                                left-0
                                pl-3.5
                                flex
                                items-center
                                pointer-events-none
                                text-slate-500
                            "
                        >
                            <i data-lucide="mail" class="w-4 h-4"></i>
                        </div>

                        <input
                            type="email"
                            id="email"
                            required
                            autocomplete="username"
                            placeholder="usuario@empresa.com"
                            class="
                                login-input
                                w-full
                                pl-10
                                pr-4
                                py-3
                                rounded-xl
                                text-sm
                                text-white
                                placeholder-slate-600
                                focus:outline-none
                            "
                        >

                    </div>

                </div>


                <div>

                    <label
                        class="
                            block
                            text-[10px]
                            font-bold
                            tracking-wider
                            text-slate-400
                            uppercase
                            mb-2
                        "
                    >
                        Contraseña
                    </label>

                    <div class="relative">

                        <div
                            class="
                                absolute
                                inset-y-0
                                left-0
                                pl-3.5
                                flex
                                items-center
                                pointer-events-none
                                text-slate-500
                            "
                        >
                            <i data-lucide="lock-keyhole" class="w-4 h-4"></i>
                        </div>

                        <input
                            type="password"
                            id="password"
                            required
                            autocomplete="current-password"
                            placeholder="Tu contraseña"
                            class="
                                login-input
                                w-full
                                pl-10
                                pr-11
                                py-3
                                rounded-xl
                                text-sm
                                text-white
                                placeholder-slate-600
                                focus:outline-none
                            "
                        >

                        <button
                            type="button"
                            onclick="togglePass()"
                            class="
                                absolute
                                inset-y-0
                                right-0
                                pr-3.5
                                flex
                                items-center
                                text-slate-500
                                hover:text-white
                                cursor-pointer
                            "
                        >
                            <i id="eyeIcon" data-lucide="eye" class="w-4 h-4"></i>
                        </button>

                    </div>

                </div>


                <button
                    type="submit"
                    id="btnSubmit"
                    class="
                        w-full
                        py-3
                        px-4
                        rounded-xl
                        font-bold
                        text-sm
                        text-white
                        bg-gradient-to-r
                        from-indigo-600
                        via-violet-600
                        to-blue-600
                        hover:from-indigo-500
                        hover:to-blue-500
                        shadow-lg
                        shadow-indigo-950/40
                        cursor-pointer
                        flex
                        items-center
                        justify-center
                        gap-2
                    "
                >
                    <span>Acceder al sistema</span>
                    <i data-lucide="arrow-right" class="w-4 h-4"></i>
                </button>

            </form>


            <div
                class="
                    mt-8
                    pt-5
                    border-t
                    border-white/5
                    flex
                    items-center
                    justify-between
                    text-[9px]
                    text-slate-600
                "
            >
                <span>SmartCell ERP</span>
                <span><?php echo date('Y'); ?></span>
            </div>

        </section>

    </main>


<script>

lucide.createIcons();


function togglePass() {

    const pass =
        document.getElementById('password');

    const eye =
        document.getElementById('eyeIcon');


    if (pass.type === 'password') {

        pass.type = 'text';

        eye.setAttribute(
            'data-lucide',
            'eye-off'
        );

    } else {

        pass.type = 'password';

        eye.setAttribute(
            'data-lucide',
            'eye'
        );
    }


    lucide.createIcons();
}


document
    .getElementById('loginForm')
    .addEventListener(
        'submit',
        async (e) => {

            e.preventDefault();


            const btn =
                document.getElementById('btnSubmit');

            const originalText =
                btn.innerHTML;


            btn.disabled = true;

            btn.innerHTML = `
                <span
                    class="
                        w-4
                        h-4
                        border-2
                        border-white/30
                        border-t-white
                        rounded-full
                        animate-spin
                    "
                ></span>

                <span>Verificando acceso...</span>
            `;


            const email =
                document
                    .getElementById('email')
                    .value
                    .trim();

            const password =
                document
                    .getElementById('password')
                    .value;


            try {

                const res = await fetch(
                    'api/auth.php',
                    {
                        method: 'POST',

                        headers: {
                            'Content-Type': 'application/json'
                        },

                        body: JSON.stringify({
                            email,
                            password
                        })
                    }
                );


                const data = await res.json();


                if (data.status === 'ok') {

                    Swal.fire({
                        icon: 'success',
                        title: 'Acceso autorizado',
                        text: 'Bienvenido a SmartCell ERP.',
                        timer: 900,
                        showConfirmButton: false,
                        background: '#0f172a',
                        color: '#f8fafc'
                    })
                    .then(() => {

                        window.location.href =
                            'index.php';
                    });

                } else {

                    Swal.fire({
                        icon: 'error',
                        title: 'No se pudo ingresar',
                        text:
                            data.message ||
                            'Verifica tus credenciales.',
                        background: '#0f172a',
                        color: '#f8fafc',
                        confirmButtonColor: '#4f46e5'
                    });
                }


            } catch (error) {

                Swal.fire({
                    icon: 'error',
                    title: 'Error de conexión',
                    text:
                        'No se pudo conectar con el servicio de autenticación.',
                    background: '#0f172a',
                    color: '#f8fafc',
                    confirmButtonColor: '#4f46e5'
                });


            } finally {

                btn.disabled = false;
                btn.innerHTML = originalText;

                lucide.createIcons();
            }
        }
    );

</script>

</body>
</html>