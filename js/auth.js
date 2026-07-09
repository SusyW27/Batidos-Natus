async function loginUserAPI(username, password) {
    try {
        const response = await fetch(API_URL + 'auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'login',
                nombre: username,
                contrasena: password
            })
        });
        const data = await response.json();
        
        if (data.success) {
            localStorage.setItem('batidos_natus_session', JSON.stringify(data.user));
            return { success: true, message: data.message, role: data.user.role };
        } else {
            return { success: false, message: data.message };
        }
    } catch (error) {
        console.error('Error en login:', error);
        return { success: false, message: 'Error de conexión con el servidor' };
    }
}

async function registerUserAPI(username, password, role = 'cliente') {
    try {
        const response = await fetch(API_URL + 'auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'register',
                nombre: username,
                contrasena: password,
                rol: role
            })
        });
        const data = await response.json();
        return data;
    } catch (error) {
        console.error('Error en registro:', error);
        return { success: false, message: 'Error de conexión con el servidor' };
    }
}

function getCurrentUser() {
    const session = localStorage.getItem('batidos_natus_session');
    if (session) {
        try {
            return JSON.parse(session);
        } catch (e) {
            return null;
        }
    }
    return null;
}

function getCurrentUsername() {
    const user = getCurrentUser();
    return user ? user.username : null;
}

function logout() {
    console.log('Ejecutando..');
    localStorage.removeItem('batidos_natus_session');
    window.location.href = 'login.html';
}

function checkAuth() {
    const currentUser = getCurrentUser();
    const currentPage = window.location.pathname.split('/').pop();
    
    if (!currentUser && currentPage !== "login.html") {
        window.location.href = "login.html";
    } else if (currentUser && currentPage === "login.html") {
        window.location.href = "dashboard.html";
    }
}

window.loginUser = loginUserAPI;
window.registerUser = registerUserAPI;
window.getCurrentUser = getCurrentUser;
window.getCurrentUsername = getCurrentUsername;
window.logout = logout;
window.checkAuth = checkAuth;

console.log('auth.js cargado con conexión a API');