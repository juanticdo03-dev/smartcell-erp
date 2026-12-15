<?php 
require_once __DIR__ . '/../api/config/auth_guard.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$userRole = strtolower((string)($_SESSION['user_role'] ?? 'user'));

$isAdmin = currentUserIsAdmin();

if (!$isAdmin) {
    header('Location: ../index.php');
    exit;
}
require_once '../includes/header.php'; 

?>

<div class="max-w-6xl mx-auto space-y-6">
    <!-- Encabezado de la página -->
    <div>
        <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Usuarios</h1>
        <p class="text-xs text-slate-500 mt-0.5">Panel exclusivo del administrador para crear usuarios y cambiar su estado activo o inactivo.</p>
    </div>

    <!-- Tarjeta: Crear Usuario -->
    <div class="bg-white rounded-2xl p-6 border border-slate-100 shadow-xs relative">
        <span class="absolute top-6 right-6 text-[10px] font-bold text-indigo-600 bg-indigo-50 px-2 py-0.5 rounded-md">Nuevo</span>
        <h2 class="text-sm font-bold text-slate-900">Crear usuario</h2>
        <p class="text-xs text-slate-400 mt-0.5 mb-5">Completa los datos básicos y define si será administrador o estará activo desde el inicio.</p>

        <form id="formCrearUsuario" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Nombre completo</label>
                    <input type="text" id="usrNombre" placeholder="Ej. Ana Gómez" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Correo electrónico</label>
                    <input type="email" id="usrEmail" placeholder="usuario@empresa.com" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none" required>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Contraseña</label>
                    <input type="password" id="usrPassword" placeholder="Mínimo 8 caracteres" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Confirmar contraseña</label>
                    <input type="password" id="usrPasswordConfirm" placeholder="Repite la contraseña" class="w-full p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none" required>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center gap-4 text-xs text-slate-600 font-medium">
                <div>
                    <label for="usrRol" class="block mb-1 font-semibold text-slate-600">Rol del usuario</label>
                    <select id="usrRol" class="p-2.5 border border-slate-200 rounded-xl text-xs bg-white focus:ring-2 focus:ring-indigo-500 outline-none">
                        <option value="user" selected>Vendedor</option>
                        <option value="tecnico_vendedor">Técnico-vendedor</option>
                        <option value="admin">Administrador</option>
                    </select>
                </div>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" id="usrActivo" checked class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span>Activar usuario al crearlo</span>
                    </label>
                </div>
                <button type="submit" class="px-6 py-2.5 bg-[#4f46e5] hover:bg-[#4338ca] text-white rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer">
                    Crear usuario
                </button>
            </div>
        </form>
    </div>

    <!-- Tarjeta: Usuarios Registrados -->
    <div class="bg-white rounded-2xl p-6 border border-slate-100 shadow-xs space-y-4">
        <div>
            <h2 class="text-sm font-bold text-slate-900">Usuarios registrados</h2>
            <p class="text-xs text-slate-400 mt-0.5">Puedes activar, desactivar o cambiar la contraseña de cualquier usuario desde aquí.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead class="text-slate-400 font-semibold text-[11px] border-b border-slate-100">
                    <tr>
                        <th class="pb-3 font-medium">Usuario</th>
                        <th class="pb-3 font-medium">Rol</th>
                        <th class="pb-3 font-medium">Estado</th>
                        <th class="pb-3 font-medium text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody id="listaUsuarios" class="divide-y divide-slate-100 text-slate-700">
                    <tr><td colspan="4" class="py-8 text-center text-slate-400">Cargando usuarios...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
async function cargarUsuarios() {
    try {
        const res = await fetch('../api/usuarios.php');
        const json = await res.json();
        const tbody = document.getElementById('listaUsuarios');

        if (!json.data || json.data.length === 0) {
            tbody.innerHTML = `<tr><td colspan="4" class="py-8 text-center text-slate-400">No hay usuarios registrados.</td></tr>`;
            return;
        }

        tbody.innerHTML = json.data.map(u => {
            const esActivo = (u.status === 'activo' || u.status === 'active' || u.status == 1);
            const esAdmin = (u.role === 'admin' || u.role === 'Administrador');
            const esTecnicoVendedor = (u.role === 'tecnico_vendedor' || u.role === 'tecnico-vendedor');

            return `
                <tr class="hover:bg-slate-50/50 transition-colors">
                    <td class="py-3.5 pr-4">
                        <p class="font-bold text-slate-900">${u.name}</p>
                        <p class="text-[11px] text-slate-400">${u.email}</p>
                    </td>
                    <td class="py-3.5 pr-4 text-slate-600 font-medium">
                        ${esAdmin ? 'Administrador' : (esTecnicoVendedor ? 'Técnico-vendedor' : 'Vendedor')}
                    </td>
                    <td class="py-3.5 pr-4">
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold ${esActivo ? 'bg-emerald-50 text-emerald-600 border border-emerald-100' : 'bg-rose-50 text-rose-600 border border-rose-100'}">
                            ${esActivo ? 'Activo' : 'Inactivo'}
                        </span>
                    </td>
                    <td class="py-3.5 text-right space-x-1 whitespace-nowrap">
                        <button onclick="alternarEstado(${u.id}, '${esActivo ? 'inactivo' : 'activo'}')" class="px-2.5 py-1 text-[11px] font-semibold text-slate-600 bg-slate-50 hover:bg-slate-100 border border-slate-200 rounded-lg cursor-pointer transition-colors">
                            ${esActivo ? 'Desactivar' : 'Activar'}
                        </button>
                        <button onclick="cambiarClave(${u.id})" class="px-2.5 py-1 text-[11px] font-semibold text-amber-600 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg cursor-pointer transition-colors">
                            Contraseña
                        </button>
                        <button onclick="cambiarRol(${u.id}, '${u.role}')" class="px-2.5 py-1 text-[11px] font-semibold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg cursor-pointer transition-colors">
                        Cambiar rol   
                        </button>
                        <button onclick="eliminarUsuario(${u.id})" class="px-2.5 py-1 text-[11px] font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg cursor-pointer transition-colors">
                            Eliminar
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    } catch (e) {
        document.getElementById('listaUsuarios').innerHTML = `<tr><td colspan="4" class="py-6 text-center text-rose-500">Error al consultar usuarios.</td></tr>`;
    }
}

document.getElementById('formCrearUsuario').addEventListener('submit', async (e) => {
    e.preventDefault();

    const pass = document.getElementById('usrPassword').value;
    const confirm = document.getElementById('usrPasswordConfirm').value;

    if (pass !== confirm) {
        Swal.fire({ icon: 'error', title: 'Error', text: 'Las contraseñas no coinciden.' });
        return;
    }

    const payload = {
        name: document.getElementById('usrNombre').value,
        email: document.getElementById('usrEmail').value,
        password: pass,
        role: document.getElementById('usrRol').value,
        is_active: document.getElementById('usrActivo').checked
    };

    const res = await fetch('../api/usuarios.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
    });
    const result = await res.json();

    if (result.status === 'ok') {
        document.getElementById('formCrearUsuario').reset();
        document.getElementById('usrActivo').checked = true;
        Swal.fire({ icon: 'success', title: 'Usuario Creado', text: result.message, timer: 1500, showConfirmButton: false });
        cargarUsuarios();
    } else {
        Swal.fire({ icon: 'error', title: 'Error', text: result.message });
    }
});

async function cambiarRol(id, rolActual) {
    const { value: nuevoRol } = await Swal.fire({
        title: 'Cambiar rol del usuario',
        input: 'select',
        inputOptions: {
            user: 'Vendedor',
            tecnico_vendedor: 'Técnico-vendedor',
            admin: 'Administrador'
        },
        inputValue: rolActual,
        inputPlaceholder: 'Selecciona un rol',
        showCancelButton: true,
        confirmButtonText: 'Guardar cambios',
        cancelButtonText: 'Cancelar',
        inputValidator: (value) => {
            if (!value) {
                return 'Debes seleccionar un rol.';
            }
        } 
    });
    if (!nuevoRol) return;

    const confirmar = await Swal.fire({
        title: '¿Confirmar cambio de rol?',
        text: 'Los permisos del usuario cambiarán según el rol seleccionado.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, cambiar rol',
        cancelButtonText: 'Cancelar'
    });
    if (!confirmar.isConfirmed) return;

    try {
        const res = await fetch('../api/usuarios.php',{
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                id: id,
                action: 'cambiar_rol',
                role: nuevoRol
            })
        });
        const json = await res.json();

        if (!res.ok || json.status !== 'ok') {
           throw new Error(json.message || 'No se pudo cambiar el rol.');
        }

        await Swal.fire('Correcto', json.message, 'success');
        cargarUsuarios();
    } catch (error) {
        Swal.fire('Error', error.message, 'error');
    }
}

async function alternarEstado(id, nuevoEstado) {
    try {
        const res = await fetch('../api/usuarios.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id: id, action: 'cambiar_estado', status: nuevoEstado })
        });
        const result = await res.json();
        if (result.status === 'ok') {
            cargarUsuarios();
        } else {
            Swal.fire({ icon: 'error', title: 'Error', text: result.message || 'No se pudo actualizar el estado.' });
        }
    } catch (e) {
        Swal.fire({ icon: 'error', title: 'Error', text: 'Error de conexión.' });
    }
}

async function cambiarClave(id) {
    const { value: nuevaClave } = await Swal.fire({
        title: 'Nueva Contraseña',
        input: 'password',
        inputPlaceholder: 'Mínimo 8 caracteres',
        showCancelButton: true,
        confirmButtonText: 'Actualizar',
        cancelButtonText: 'Cancelar',
        inputValidator: (value) => {
            if (!value || value.length < 8) {
                return 'La contraseña debe contener al menos 8 caracteres.';
            }
        }
    });

    if (nuevaClave) {
        try {
            const res = await fetch('../api/usuarios.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id: id, action: 'cambiar_clave', password: nuevaClave })
            });
            const result = await res.json();
            if (result.status === 'ok') {
                Swal.fire({ icon: 'success', title: 'Actualizada', text: result.message, timer: 1500, showConfirmButton: false });
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: result.message || 'No se pudo actualizar la contraseña.' });
            }
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error', text: 'Error de conexión.' });
        }
    }
}

async function eliminarUsuario(id) {
    const confirm = await Swal.fire({
        title: '¿Eliminar usuario?',
        text: 'Se dará de baja el acceso al sistema',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, borrar',
        cancelButtonText: 'Cancelar'
    });

    if (confirm.isConfirmed) {
        try {
            const res = await fetch('../api/usuarios.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id: id, action: 'eliminar' })
            });
            const result = await res.json();
            if (result.status === 'ok') {
                cargarUsuarios();
                Swal.fire({ icon: 'success', title: 'Eliminado', timer: 1200, showConfirmButton: false });
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: result.message || 'No se pudo eliminar el usuario.' });
            }
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error', text: 'Error de conexión.' });
        }
    }
}

cargarUsuarios();
</script>

<?php require_once '../includes/footer.php'; ?>