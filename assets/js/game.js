const API_BASE = 'api';
let gameState = {
    userId: null,
    villageId: null,
    village: null,
    buildings: {},
    troops: {},
    buildQueue: [],
    troopQueue: [],
    production: { wood: 0, clay: 0, iron: 0 },
    maxStorage: 1000,
    targetVillageId: null,
};

let resourceTimers = null;
let queueTimers = [];
let refreshInterval = null;

const BUILDING_ICONS = {
    headquarters: '🏛️', timber_camp: '🪵', clay_pit: '🏺', iron_mine: '⛏️',
    warehouse: '📦', farm: '🌾', barracks: '⚔️', wall: '🏰'
};

const TROOP_ICONS = {
    spear: '🔱', sword: '⚔️', archer: '🏹',
    light_cavalry: '🐎', heavy_cavalry: '🦄', ram: '🪵', catapult: '💣'
};

// ========== API HELPERS ==========
async function api(endpoint, options = {}) {
    const url = `${API_BASE}/${endpoint}`;
    const config = { credentials: 'same-origin', ...options };
    if (options.body && typeof options.body === 'object') {
        config.headers = { 'Content-Type': 'application/json', ...(options.headers || {}) };
        config.body = JSON.stringify(options.body);
    }
    const res = await fetch(url, config);
    const data = await res.json();
    if (!res.ok || data.error) {
        throw new Error(data.error || 'Erro na requisição');
    }
    return data;
}

function showAlert(msg, type = 'error') {
    const el = document.getElementById('authAlert');
    if (el) {
        el.innerHTML = `<div class="alert alert-${type}">${msg}</div>`;
        setTimeout(() => el.innerHTML = '', 5000);
    }
}

function showGameAlert(msg, type = 'success') {
    const overlay = document.getElementById('modalOverlay');
    const content = document.getElementById('modalContent');
    content.innerHTML = `
        <button class="modal-close" onclick="closeModal()">&times;</button>
        <div class="alert alert-${type}" style="margin:0">${msg}</div>
    `;
    overlay.classList.add('active');
    setTimeout(closeModal, 3000);
}

function closeModal() {
    document.getElementById('modalOverlay').classList.remove('active');
}

// ========== AUTH ==========
function switchTab(tab) {
    document.querySelectorAll('.login-tab').forEach(t => t.classList.remove('active'));
    document.querySelector(`.login-tab:${tab === 'login' ? 'first-child' : 'last-child'}`).classList.add('active');
    document.getElementById('loginForm').style.display = tab === 'login' ? 'block' : 'none';
    document.getElementById('registerForm').style.display = tab === 'register' ? 'block' : 'none';
}

async function handleLogin(e) {
    e.preventDefault();
    try {
        const data = await api('auth.php?action=login', {
            method: 'POST',
            body: {
                username: document.getElementById('loginUsername').value,
                password: document.getElementById('loginPassword').value,
            }
        });
        gameState.userId = data.user_id;
        enterGame();
    } catch (err) {
        showAlert(err.message);
    }
}

async function handleRegister(e) {
    e.preventDefault();
    try {
        const data = await api('auth.php?action=register', {
            method: 'POST',
            body: {
                username: document.getElementById('regUsername').value,
                email: document.getElementById('regEmail').value,
                password: document.getElementById('regPassword').value,
            }
        });
        gameState.userId = data.user_id;
        enterGame();
    } catch (err) {
        showAlert(err.message);
    }
}

async function handleLogout() {
    await api('auth.php?action=logout');
    clearInterval(refreshInterval);
    clearInterval(resourceTimers);
    document.getElementById('loginPage').style.display = 'flex';
    document.getElementById('gameWrapper').style.display = 'none';
}

async function checkAuth() {
    try {
        const data = await api('auth.php?action=check');
        if (data.logged_in) {
            gameState.userId = data.user.id;
            enterGame();
        }
    } catch (e) {}
}

// ========== GAME INIT ==========
async function enterGame() {
    document.getElementById('loginPage').style.display = 'none';
    document.getElementById('gameWrapper').style.display = 'flex';
    await loadVillageData();
    startResourceCounters();
    refreshInterval = setInterval(loadVillageData, 60000);
}

async function loadVillageData() {
    try {
        const params = gameState.villageId ? `&village_id=${gameState.villageId}` : '';
        const data = await api(`village.php?action=info${params}`);
        gameState.village = data.village;
        gameState.villageId = data.village.id;
        gameState.buildings = data.buildings;
        gameState.troops = data.troops;
        gameState.buildQueue = data.build_queue;
        gameState.troopQueue = data.troop_queue;
        gameState.production = data.production;
        gameState.maxStorage = data.max_storage;
        updateUI();
    } catch (err) {
        console.error('Erro ao carregar aldeia:', err);
    }
}

// ========== UI UPDATE ==========
function updateUI() {
    const v = gameState.village;
    if (!v) return;

    document.getElementById('resWood').textContent = Math.floor(v.wood);
    document.getElementById('resClay').textContent = Math.floor(v.clay);
    document.getElementById('resIron').textContent = Math.floor(v.iron);
    document.getElementById('resPop').textContent = `${v.population}/${v.max_population}`;

    document.getElementById('rateWood').textContent = `(+${Math.floor(gameState.production.wood)}/h)`;
    document.getElementById('rateClay').textContent = `(+${Math.floor(gameState.production.clay)}/h)`;
    document.getElementById('rateIron').textContent = `(+${Math.floor(gameState.production.iron)}/h)`;

    const maxS = gameState.maxStorage;
    ['resWood', 'resClay', 'resIron'].forEach(id => {
        const el = document.getElementById(id);
        el.classList.toggle('storage-warn', parseInt(el.textContent) >= maxS);
    });

    document.getElementById('villageNameDisplay').textContent = v.name;
    document.getElementById('villageCoordsDisplay').textContent = `(${v.x}|${v.y})`;

    document.getElementById('prodWood').textContent = Math.floor(gameState.production.wood) + '/h';
    document.getElementById('prodClay').textContent = Math.floor(gameState.production.clay) + '/h';
    document.getElementById('prodIron').textContent = Math.floor(gameState.production.iron) + '/h';
    document.getElementById('storageCapacity').textContent = maxS.toLocaleString();

    document.getElementById('villagePoints').textContent = v.points;
    document.getElementById('villageCoords').textContent = `${v.x}|${v.y}`;
    document.getElementById('villageLoyalty').textContent = v.loyalty + '%';

    renderOverviewBuildings();
    renderOverviewTroops();
    renderBuildQueue('overviewBuildQueue');
    renderTroopQueue('overviewTroopQueue');
}

function renderOverviewBuildings() {
    const el = document.getElementById('overviewBuildings');
    let html = '<table>';
    for (const [type, level] of Object.entries(gameState.buildings)) {
        if (level > 0) {
            html += `<tr><td>${BUILDING_ICONS[type] || ''} ${getBuildingName(type)}</td><td>Nível ${level}</td></tr>`;
        }
    }
    html += '</table>';
    el.innerHTML = html;
}

function renderOverviewTroops() {
    const el = document.getElementById('overviewTroops');
    let html = '<table>';
    let hasTroops = false;
    for (const [type, qty] of Object.entries(gameState.troops)) {
        if (qty > 0) {
            html += `<tr><td>${TROOP_ICONS[type] || ''} ${getTroopName(type)}</td><td>${qty}</td></tr>`;
            hasTroops = true;
        }
    }
    if (!hasTroops) html += '<tr><td colspan="2" style="color:var(--text-dim)">Nenhuma tropa</td></tr>';
    html += '</table>';
    el.innerHTML = html;
}

function renderBuildQueue(containerId) {
    const el = document.getElementById(containerId);
    if (!gameState.buildQueue.length) {
        el.innerHTML = '<div style="color:var(--text-dim);font-size:0.85rem;padding:8px">Nenhuma construção em andamento</div>';
        return;
    }
    let html = '';
    gameState.buildQueue.forEach(item => {
        const remaining = Math.max(0, Math.floor((new Date(item.completes_at).getTime() - Date.now()) / 1000));
        html += `
            <div class="queue-item">
                <div>
                    ${BUILDING_ICONS[item.building_type] || ''} ${getBuildingName(item.building_type)} Nível ${item.target_level}
                </div>
                <div style="display:flex;align-items:center;gap:8px">
                    <span class="queue-timer" data-completes="${item.completes_at}">${formatTime(remaining)}</span>
                    <button class="btn btn-danger btn-sm" onclick="cancelBuild(${item.id})">X</button>
                </div>
            </div>`;
    });
    el.innerHTML = html;
}

function renderTroopQueue(containerId) {
    const el = document.getElementById(containerId);
    if (!gameState.troopQueue.length) {
        el.innerHTML = '<div style="color:var(--text-dim);font-size:0.85rem;padding:8px">Nenhum recrutamento em andamento</div>';
        return;
    }
    let html = '';
    gameState.troopQueue.forEach(item => {
        const remaining = Math.max(0, Math.floor((new Date(item.completes_at).getTime() - Date.now()) / 1000));
        html += `
            <div class="queue-item">
                <div>${TROOP_ICONS[item.troop_type] || ''} ${item.quantity}x ${getTroopName(item.troop_type)}</div>
                <div style="display:flex;align-items:center;gap:8px">
                    <span class="queue-timer" data-completes="${item.completes_at}">${formatTime(remaining)}</span>
                    <button class="btn btn-danger btn-sm" onclick="cancelRecruit(${item.id})">X</button>
                </div>
            </div>`;
    });
    el.innerHTML = html;
}

// ========== RESOURCE COUNTERS ==========
function startResourceCounters() {
    if (resourceTimers) clearInterval(resourceTimers);
    resourceTimers = setInterval(() => {
        if (!gameState.village) return;
        const v = gameState.village;
        const maxS = gameState.maxStorage;
        const perSec = {
            wood: gameState.production.wood / 3600,
            clay: gameState.production.clay / 3600,
            iron: gameState.production.iron / 3600,
        };

        v.wood = Math.min(maxS, v.wood + perSec.wood);
        v.clay = Math.min(maxS, v.clay + perSec.clay);
        v.iron = Math.min(maxS, v.iron + perSec.iron);

        document.getElementById('resWood').textContent = Math.floor(v.wood);
        document.getElementById('resClay').textContent = Math.floor(v.clay);
        document.getElementById('resIron').textContent = Math.floor(v.iron);

        ['resWood', 'resClay', 'resIron'].forEach(id => {
            const el = document.getElementById(id);
            el.classList.toggle('storage-warn', parseInt(el.textContent) >= maxS);
        });

        document.querySelectorAll('.queue-timer[data-completes]').forEach(el => {
            const completes = new Date(el.dataset.completes).getTime();
            const remaining = Math.max(0, Math.floor((completes - Date.now()) / 1000));
            el.textContent = formatTime(remaining);
            if (remaining <= 0) {
                el.textContent = 'Concluído!';
                el.style.color = 'var(--green-light)';
            }
        });
    }, 1000);
}

// ========== PANELS ==========
function showPanel(name) {
    document.querySelectorAll('.panel').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));

    document.getElementById(`panel-${name}`).classList.add('active');
    document.querySelector(`.nav-item[data-panel="${name}"]`).classList.add('active');

    if (name === 'buildings') loadBuildings();
    if (name === 'barracks') loadBarracks();
    if (name === 'map') initMap();
    if (name === 'rally') loadRallyPoint();
    if (name === 'reports') loadReports();
}

// ========== BUILDINGS ==========
async function loadBuildings() {
    const el = document.getElementById('buildingsList');
    el.innerHTML = '<div class="loading-overlay"><span class="spinner"></span> Carregando...</div>';

    try {
        const data = await api(`build.php?action=info&village_id=${gameState.villageId}`);
        let html = '';

        for (const [type, info] of Object.entries(data.buildings)) {
            const icon = BUILDING_ICONS[type] || '🏠';
            const atMax = info.level >= info.max_level;
            const cost = info.next_cost;
            const canAfford = cost && gameState.village &&
                gameState.village.wood >= cost.wood &&
                gameState.village.clay >= cost.clay &&
                gameState.village.iron >= cost.iron;

            html += `
                <div class="building-card">
                    <div class="building-icon">${icon}</div>
                    <div class="building-info">
                        <div class="building-name">${info.name}</div>
                        <div class="building-level">Nível ${info.level}/${info.max_level}</div>
                        <div style="font-size:0.75rem;color:var(--text-dim);margin-bottom:6px">${info.description}</div>
                        ${!atMax ? `
                            <div class="building-cost">
                                <span class="cost-item ${!canAfford && cost && gameState.village.wood < cost.wood ? 'insufficient' : ''}">
                                    <span class="resource-icon wood" style="width:14px;height:14px;font-size:0.5rem">M</span> ${cost.wood}
                                </span>
                                <span class="cost-item ${!canAfford && cost && gameState.village.clay < cost.clay ? 'insufficient' : ''}">
                                    <span class="resource-icon clay" style="width:14px;height:14px;font-size:0.5rem">A</span> ${cost.clay}
                                </span>
                                <span class="cost-item ${!canAfford && cost && gameState.village.iron < cost.iron ? 'insufficient' : ''}">
                                    <span class="resource-icon iron" style="width:14px;height:14px;font-size:0.5rem">F</span> ${cost.iron}
                                </span>
                                <span class="cost-item">⏱ ${formatTime(info.next_time)}</span>
                            </div>
                        ` : ''}
                        <div class="building-actions">
                            ${atMax ? '<span style="color:var(--green-light);font-size:0.8rem">Nível máximo</span>' :
                              `<button class="btn btn-success btn-sm" onclick="upgradeBuild('${type}')" ${!canAfford ? 'disabled' : ''}>
                                  Melhorar para ${info.level + 1}
                              </button>`}
                        </div>
                    </div>
                </div>`;
        }

        el.innerHTML = html;
    } catch (err) {
        el.innerHTML = `<div class="alert alert-error">${err.message}</div>`;
    }
}

async function upgradeBuild(type) {
    try {
        const data = await api('build.php?action=upgrade', {
            method: 'POST',
            body: { village_id: gameState.villageId, building_type: type }
        });
        showGameAlert(data.message, 'success');
        await loadVillageData();
        loadBuildings();
    } catch (err) {
        showGameAlert(err.message, 'error');
    }
}

async function cancelBuild(queueId) {
    try {
        const data = await api('build.php?action=cancel', {
            method: 'POST',
            body: { queue_id: queueId }
        });
        showGameAlert(data.message, 'success');
        await loadVillageData();
    } catch (err) {
        showGameAlert(err.message, 'error');
    }
}

// ========== BARRACKS ==========
async function loadBarracks() {
    const el = document.getElementById('barracksContent');
    el.innerHTML = '<div class="loading-overlay"><span class="spinner"></span> Carregando...</div>';

    try {
        const data = await api(`recruit.php?action=info&village_id=${gameState.villageId}`);

        let html = `<div class="card"><div class="card-title">Quartel Nível ${data.barracks_level}</div>`;

        if (data.barracks_level < 1) {
            html += '<p style="color:var(--text-dim)">Construa um Quartel para treinar tropas.</p></div>';
            el.innerHTML = html;
            return;
        }

        html += `<table>
            <thead><tr>
                <th>Tropa</th><th>Disponível</th><th>Custo</th><th>Tempo</th><th>Ataque</th><th>Defesa</th><th>Quantidade</th><th></th>
            </tr></thead><tbody>`;

        for (const [type, info] of Object.entries(data.troops)) {
            const available = gameState.troops[type] || 0;
            const canTrain = info.available;
            const icon = TROOP_ICONS[type] || '👤';

            html += `<tr style="opacity:${canTrain ? '1' : '0.5'}">
                <td>${icon} ${info.name}</td>
                <td>${available}</td>
                <td style="font-size:0.75rem">
                    <span style="color:var(--wood-color)">M:${info.cost.wood}</span>
                    <span style="color:var(--clay-color)">A:${info.cost.clay}</span>
                    <span style="color:var(--iron-color)">F:${info.cost.iron}</span>
                </td>
                <td>${formatTime(info.time)}</td>
                <td>${info.attack}</td>
                <td>${info.def_general}/${info.def_cavalry}</td>
                <td>
                    <input type="number" id="recruit_${type}" min="0" max="500" value="0"
                           style="width:60px;padding:4px;background:var(--bg-input);border:1px solid var(--border-light);border-radius:4px;color:var(--text-primary);text-align:center"
                           ${!canTrain ? 'disabled' : ''}>
                </td>
                <td>
                    <button class="btn btn-success btn-sm" onclick="recruitTroop('${type}')" ${!canTrain ? 'disabled' : ''}>
                        Treinar
                    </button>
                    ${!canTrain ? '<div style="font-size:0.65rem;color:var(--text-dim)">Quartel Nv.' + info.min_barracks + '</div>' : ''}
                </td>
            </tr>`;
        }

        html += '</tbody></table></div>';

        html += `<div class="card" style="margin-top:16px">
            <div class="card-title">Fila de Recrutamento</div>
            <div id="barracksTroopQueue" class="queue-container"></div>
        </div>`;

        el.innerHTML = html;
        renderTroopQueue('barracksTroopQueue');
    } catch (err) {
        el.innerHTML = `<div class="alert alert-error">${err.message}</div>`;
    }
}

async function recruitTroop(type) {
    const input = document.getElementById(`recruit_${type}`);
    const qty = parseInt(input.value);
    if (!qty || qty < 1) {
        showGameAlert('Informe uma quantidade válida.', 'error');
        return;
    }
    try {
        const data = await api('recruit.php?action=train', {
            method: 'POST',
            body: { village_id: gameState.villageId, troop_type: type, quantity: qty }
        });
        showGameAlert(data.message, 'success');
        input.value = 0;
        await loadVillageData();
        loadBarracks();
    } catch (err) {
        showGameAlert(err.message, 'error');
    }
}

async function cancelRecruit(queueId) {
    try {
        const data = await api('recruit.php?action=cancel', {
            method: 'POST',
            body: { queue_id: queueId }
        });
        showGameAlert(data.message, 'success');
        await loadVillageData();
    } catch (err) {
        showGameAlert(err.message, 'error');
    }
}

// ========== MAP ==========
let mapData = [];
let mapCenterX = 250, mapCenterY = 250;
const TILE_SIZE = 28;
const MAP_RANGE = 15;

function initMap() {
    if (gameState.village) {
        mapCenterX = gameState.village.x;
        mapCenterY = gameState.village.y;
        document.getElementById('mapX').value = mapCenterX;
        document.getElementById('mapY').value = mapCenterY;
    }
    loadMap();
}

async function loadMap() {
    mapCenterX = parseInt(document.getElementById('mapX').value) || 250;
    mapCenterY = parseInt(document.getElementById('mapY').value) || 250;

    try {
        const data = await api(`map.php?action=data&min_x=${mapCenterX - MAP_RANGE}&min_y=${mapCenterY - MAP_RANGE}&max_x=${mapCenterX + MAP_RANGE}&max_y=${mapCenterY + MAP_RANGE}`);
        mapData = data.villages;
        renderMap();
    } catch (err) {
        console.error('Map error:', err);
    }
}

function centerOnVillage() {
    if (gameState.village) {
        document.getElementById('mapX').value = gameState.village.x;
        document.getElementById('mapY').value = gameState.village.y;
        loadMap();
    }
}

function renderMap() {
    const container = document.querySelector('.map-container');
    const canvas = document.getElementById('mapCanvas');
    const ctx = canvas.getContext('2d');

    const cols = MAP_RANGE * 2 + 1;
    const rows = MAP_RANGE * 2 + 1;
    canvas.width = cols * TILE_SIZE;
    canvas.height = rows * TILE_SIZE;

    ctx.fillStyle = '#1a2810';
    ctx.fillRect(0, 0, canvas.width, canvas.height);

    for (let dx = 0; dx < cols; dx++) {
        for (let dy = 0; dy < rows; dy++) {
            const x = dx * TILE_SIZE;
            const y = dy * TILE_SIZE;
            const worldX = mapCenterX - MAP_RANGE + dx;
            const worldY = mapCenterY - MAP_RANGE + dy;

            const shade = ((dx + dy) % 2 === 0) ? '#1e2e14' : '#223416';
            ctx.fillStyle = shade;
            ctx.fillRect(x, y, TILE_SIZE, TILE_SIZE);

            ctx.strokeStyle = '#2a3a1a';
            ctx.lineWidth = 0.5;
            ctx.strokeRect(x, y, TILE_SIZE, TILE_SIZE);

            const village = mapData.find(v => v.x == worldX && v.y == worldY);
            if (village) {
                const isOwn = village.user_id == gameState.userId;
                ctx.fillStyle = isOwn ? '#4a8c3f' : '#8b1a1a';
                ctx.fillRect(x + 3, y + 3, TILE_SIZE - 6, TILE_SIZE - 6);
                ctx.strokeStyle = isOwn ? '#6ab85f' : '#c43333';
                ctx.lineWidth = 1.5;
                ctx.strokeRect(x + 3, y + 3, TILE_SIZE - 6, TILE_SIZE - 6);

                ctx.fillStyle = '#fff';
                ctx.font = '8px sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(village.points, x + TILE_SIZE / 2, y + TILE_SIZE / 2 + 3);
            }

            if (worldX === mapCenterX && worldY === mapCenterY && !mapData.find(v => v.x == worldX && v.y == worldY)) {
                ctx.strokeStyle = '#c9a227';
                ctx.lineWidth = 1;
                ctx.strokeRect(x + 1, y + 1, TILE_SIZE - 2, TILE_SIZE - 2);
            }
        }
    }

    ctx.fillStyle = 'rgba(201,162,39,0.7)';
    ctx.font = '9px sans-serif';
    ctx.textAlign = 'center';
    for (let dx = 0; dx < cols; dx += 5) {
        const worldX = mapCenterX - MAP_RANGE + dx;
        ctx.fillText(worldX, dx * TILE_SIZE + TILE_SIZE / 2, 10);
    }
    for (let dy = 0; dy < rows; dy += 5) {
        const worldY = mapCenterY - MAP_RANGE + dy;
        ctx.textAlign = 'left';
        ctx.fillText(worldY, 2, dy * TILE_SIZE + TILE_SIZE / 2);
    }

    canvas.onmousemove = (e) => {
        const rect = canvas.getBoundingClientRect();
        const mx = e.clientX - rect.left;
        const my = e.clientY - rect.top;
        const tileX = Math.floor(mx / TILE_SIZE);
        const tileY = Math.floor(my / TILE_SIZE);
        const worldX = mapCenterX - MAP_RANGE + tileX;
        const worldY = mapCenterY - MAP_RANGE + tileY;

        const village = mapData.find(v => v.x == worldX && v.y == worldY);
        const tooltip = document.getElementById('mapTooltip');

        if (village) {
            tooltip.style.display = 'block';
            tooltip.style.left = (tileX * TILE_SIZE + TILE_SIZE + 5) + 'px';
            tooltip.style.top = (tileY * TILE_SIZE) + 'px';
            const isOwn = village.user_id == gameState.userId;
            tooltip.innerHTML = `
                <div style="color:var(--gold);font-weight:700">${village.name}</div>
                <div>Jogador: ${village.username}</div>
                <div>Pontos: ${village.points}</div>
                <div>Coords: ${village.x}|${village.y}</div>
                ${!isOwn ? '<div style="margin-top:4px;color:var(--red-light);font-size:0.75rem">Clique para atacar</div>' : ''}
            `;
        } else {
            tooltip.style.display = 'none';
        }
    };

    canvas.onmouseleave = () => {
        document.getElementById('mapTooltip').style.display = 'none';
    };

    canvas.onclick = (e) => {
        const rect = canvas.getBoundingClientRect();
        const mx = e.clientX - rect.left;
        const my = e.clientY - rect.top;
        const tileX = Math.floor(mx / TILE_SIZE);
        const tileY = Math.floor(my / TILE_SIZE);
        const worldX = mapCenterX - MAP_RANGE + tileX;
        const worldY = mapCenterY - MAP_RANGE + tileY;

        const village = mapData.find(v => v.x == worldX && v.y == worldY);
        if (village && village.user_id != gameState.userId) {
            document.getElementById('attackX').value = village.x;
            document.getElementById('attackY').value = village.y;
            gameState.targetVillageId = village.id;
            showPanel('rally');
            findVillageByCoords();
        }
    };
}

// ========== RALLY POINT / COMBAT ==========
async function loadRallyPoint() {
    const formEl = document.getElementById('combatForm');
    let html = '';

    const troopTypes = ['spear', 'sword', 'archer', 'light_cavalry', 'heavy_cavalry', 'ram', 'catapult'];
    for (const type of troopTypes) {
        const available = gameState.troops[type] || 0;
        html += `
            <div class="troop-input">
                <label>${TROOP_ICONS[type]} ${getTroopName(type)} <span class="avail">(${available})</span></label>
                <input type="number" id="send_${type}" min="0" max="${available}" value="0"
                       onchange="updateAttackButton()" oninput="updateAttackButton()">
            </div>`;
    }
    formEl.innerHTML = html;

    loadCommands();
}

function updateAttackButton() {
    const troopTypes = ['spear', 'sword', 'archer', 'light_cavalry', 'heavy_cavalry', 'ram', 'catapult'];
    let total = 0;
    troopTypes.forEach(type => {
        total += parseInt(document.getElementById(`send_${type}`).value) || 0;
    });
    document.getElementById('btnAttack').disabled = total === 0 || !gameState.targetVillageId;
}

async function findVillageByCoords() {
    const x = parseInt(document.getElementById('attackX').value);
    const y = parseInt(document.getElementById('attackY').value);
    const info = document.getElementById('targetVillageInfo');

    try {
        const data = await api(`map.php?action=data&min_x=${x}&min_y=${y}&max_x=${x}&max_y=${y}`);
        const village = data.villages.find(v => v.x == x && v.y == y);
        if (village) {
            gameState.targetVillageId = village.id;
            info.innerHTML = `<strong>${village.name}</strong> - ${village.username} (${village.points} pts)`;
            updateAttackButton();
        } else {
            info.innerHTML = '<span style="color:var(--text-dim)">Nenhuma aldeia encontrada nessas coordenadas.</span>';
            gameState.targetVillageId = null;
            updateAttackButton();
        }
    } catch (err) {
        info.innerHTML = `<span style="color:var(--red-light)">${err.message}</span>`;
    }
}

async function sendAttack() {
    const troopTypes = ['spear', 'sword', 'archer', 'light_cavalry', 'heavy_cavalry', 'ram', 'catapult'];
    const body = {
        source_village_id: gameState.villageId,
        target_village_id: gameState.targetVillageId,
    };

    troopTypes.forEach(type => {
        body[type] = parseInt(document.getElementById(`send_${type}`).value) || 0;
    });

    try {
        const data = await api('combat.php?action=attack', { method: 'POST', body });
        showGameAlert(data.message + ' Chegada: ' + data.arrival_time, 'success');
        await loadVillageData();
        loadRallyPoint();
    } catch (err) {
        showGameAlert(err.message, 'error');
    }
}

async function loadCommands() {
    const el = document.getElementById('activeCommands');
    try {
        const data = await api(`combat.php?action=commands&village_id=${gameState.villageId}`);
        let html = '';

        if (data.outgoing.length) {
            html += '<h4 style="color:var(--gold);font-size:0.9rem;margin-bottom:8px">Ataques Enviados</h4>';
            data.outgoing.forEach(cmd => {
                const remaining = Math.max(0, Math.floor((new Date(cmd.arrival_time).getTime() - Date.now()) / 1000));
                html += `<div class="queue-item">
                    <div>⚔️ Ataque a ${cmd.target_name} (${cmd.target_x}|${cmd.target_y})</div>
                    <span class="queue-timer" data-completes="${cmd.arrival_time}">${formatTime(remaining)}</span>
                </div>`;
            });
        }

        if (data.incoming.length) {
            html += '<h4 style="color:var(--red-light);font-size:0.9rem;margin:12px 0 8px">Ataques Recebidos!</h4>';
            data.incoming.forEach(cmd => {
                const remaining = Math.max(0, Math.floor((new Date(cmd.arrival_time).getTime() - Date.now()) / 1000));
                html += `<div class="queue-item" style="border-color:var(--red)">
                    <div>🛡️ Ataque de ${cmd.source_name} (${cmd.source_x}|${cmd.source_y})</div>
                    <span class="queue-timer" data-completes="${cmd.arrival_time}" style="color:var(--red-light)">${formatTime(remaining)}</span>
                </div>`;
            });
        }

        if (!data.outgoing.length && !data.incoming.length) {
            html = '<div style="color:var(--text-dim);font-size:0.85rem;padding:8px">Nenhum comando ativo</div>';
        }

        el.innerHTML = html;
    } catch (err) {
        el.innerHTML = `<div style="color:var(--text-dim)">Erro ao carregar comandos</div>`;
    }
}

// ========== REPORTS ==========
async function loadReports() {
    const listEl = document.getElementById('reportsList');
    const detailEl = document.getElementById('reportDetail');
    listEl.style.display = 'block';
    detailEl.style.display = 'none';

    try {
        const data = await api('combat.php?action=reports');
        if (!data.reports.length) {
            listEl.innerHTML = '<div style="color:var(--text-dim);padding:16px">Nenhum relatório.</div>';
            return;
        }

        let html = '';
        data.reports.forEach(report => {
            const icon = report.report_type === 'attack' ? '⚔️' : (report.report_type === 'defense' ? '🛡️' : '📜');
            const isVictory = report.title.startsWith('VITÓRIA');
            const isDefeat = report.title.startsWith('DERROTA');
            html += `
                <div class="report-item ${report.is_read == 0 ? 'unread' : ''}" onclick="viewReport(${report.id})">
                    <span class="report-icon">${icon}</span>
                    <span class="report-title" style="color:${isVictory ? 'var(--green-light)' : isDefeat ? 'var(--red-light)' : 'var(--text-primary)'}">${report.title}</span>
                    <span class="report-time">${formatDate(report.created_at)}</span>
                </div>`;
        });
        listEl.innerHTML = html;
    } catch (err) {
        listEl.innerHTML = `<div class="alert alert-error">${err.message}</div>`;
    }
}

async function viewReport(reportId) {
    const listEl = document.getElementById('reportsList');
    const detailEl = document.getElementById('reportDetail');

    try {
        const data = await api(`combat.php?action=report&report_id=${reportId}`);
        const report = data.report;
        const content = JSON.parse(report.content);
        const isVictory = content.result === 'VITÓRIA';

        let html = `
            <button class="btn btn-sm btn-info" onclick="loadReports()" style="margin-bottom:16px">&larr; Voltar</button>
            <h3>${report.title}</h3>
            <div class="battle-result ${isVictory ? 'victory' : 'defeat'}">${content.result}</div>

            <div class="grid grid-2" style="margin-top:16px">
                <div class="card">
                    <div class="card-title">Atacante</div>
                    <table>
                        <thead><tr><th>Tropa</th><th>Enviado</th><th>Perdas</th><th>Sobreviveu</th></tr></thead>
                        <tbody>`;

        for (const [type, qty] of Object.entries(content.attacker_troops)) {
            if (qty > 0) {
                const survived = content.attacker_surviving[type] || 0;
                const lost = qty - survived;
                html += `<tr>
                    <td>${TROOP_ICONS[type] || ''} ${getTroopName(type)}</td>
                    <td>${qty}</td>
                    <td style="color:var(--red-light)">${lost}</td>
                    <td style="color:var(--green-light)">${survived}</td>
                </tr>`;
            }
        }

        html += `</tbody></table></div>
                <div class="card">
                    <div class="card-title">Defensor</div>
                    <table>
                        <thead><tr><th>Tropa</th><th>Tinha</th><th>Perdas</th><th>Sobreviveu</th></tr></thead>
                        <tbody>`;

        let hasDefenders = false;
        for (const [type, qty] of Object.entries(content.defender_troops)) {
            if (qty > 0) {
                hasDefenders = true;
                const survived = content.defender_surviving[type] || 0;
                const lost = qty - survived;
                html += `<tr>
                    <td>${TROOP_ICONS[type] || ''} ${getTroopName(type)}</td>
                    <td>${qty}</td>
                    <td style="color:var(--red-light)">${lost}</td>
                    <td style="color:var(--green-light)">${survived}</td>
                </tr>`;
            }
        }

        if (!hasDefenders) html += '<tr><td colspan="4" style="color:var(--text-dim)">Sem tropas defensoras</td></tr>';

        html += `</tbody></table></div></div>`;

        if (content.loot && (content.loot.wood > 0 || content.loot.clay > 0 || content.loot.iron > 0)) {
            html += `<div class="card" style="margin-top:16px">
                <div class="card-title">Saque</div>
                <div style="display:flex;gap:16px;font-size:0.9rem">
                    <span><span class="resource-icon wood" style="display:inline-flex;width:16px;height:16px;font-size:0.5rem">M</span> ${content.loot.wood}</span>
                    <span><span class="resource-icon clay" style="display:inline-flex;width:16px;height:16px;font-size:0.5rem">A</span> ${content.loot.clay}</span>
                    <span><span class="resource-icon iron" style="display:inline-flex;width:16px;height:16px;font-size:0.5rem">F</span> ${content.loot.iron}</span>
                </div>
            </div>`;
        }

        html += `<div style="margin-top:12px;font-size:0.75rem;color:var(--text-dim)">
            Muralha do defensor: Nível ${content.wall_level || 0}
        </div>`;

        listEl.style.display = 'none';
        detailEl.style.display = 'block';
        detailEl.innerHTML = html;
    } catch (err) {
        showGameAlert(err.message, 'error');
    }
}

// ========== HELPERS ==========
function formatTime(seconds) {
    if (seconds <= 0) return '0:00';
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = seconds % 60;
    if (h > 0) return `${h}:${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
    return `${m}:${String(s).padStart(2, '0')}`;
}

function formatDate(dateStr) {
    const d = new Date(dateStr);
    return d.toLocaleDateString('pt-BR') + ' ' + d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
}

const BUILDING_NAMES = {
    headquarters: 'Edifício Principal', timber_camp: 'Serraria', clay_pit: 'Poço de Argila',
    iron_mine: 'Mina de Ferro', warehouse: 'Armazém', farm: 'Fazenda',
    barracks: 'Quartel', wall: 'Muralha'
};

const TROOP_NAMES = {
    spear: 'Lanceiro', sword: 'Espadachim', archer: 'Arqueiro',
    light_cavalry: 'Cav. Leve', heavy_cavalry: 'Cav. Pesada',
    ram: 'Aríete', catapult: 'Catapulta'
};

function getBuildingName(type) { return BUILDING_NAMES[type] || type; }
function getTroopName(type) { return TROOP_NAMES[type] || type; }

// ========== INIT ==========
checkAuth();
