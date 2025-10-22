/**
 * File: staff.js
 * Purpose: Handles functionality for the new Staff Dashboard.
 */

document.addEventListener('DOMContentLoaded', () => {
    const API_URL = 'api/staff.php';
    const token = localStorage.getItem('token');
    const user = JSON.parse(localStorage.getItem('user'));

    // --- Auth Check ---
    /*
    if (!token || !user || (user.role !== 'staff' && user.role !== 'admin')) {
        window.location.href = 'login.html';
        return;
    }
    */
    document.getElementById('staff-email').textContent = user.email;

    // --- Logout ---
    document.getElementById('logout-btn').addEventListener('click', (e) => {
        e.preventDefault();
        localStorage.removeItem('token');
        localStorage.removeItem('user');
        window.location.href = 'index.html';
    });

    // --- Tab Navigation ---
    const tabs = document.querySelectorAll('.admin-tab');
    const panels = document.querySelectorAll('.admin-content-panel');
    tabs.forEach(tab => {
        tab.addEventListener('click', (e) => {
            e.preventDefault();
            const targetId = tab.dataset.target;
            
            tabs.forEach(t => t.classList.remove('active'));
            panels.forEach(p => p.classList.remove('active'));
            
            tab.classList.add('active');
            document.getElementById(targetId).classList.add('active');
            
            // Load content for the clicked tab
            loadTabContent(targetId);
        });
    });

    // --- Data Fetching ---
    const fetchData = async (action, params = {}) => {
        const query = new URLSearchParams({ action, ...params }).toString();
        const response = await fetch(`${API_URL}?${query}`, {
            headers: { 'Authorization': `Bearer ${token}` }
        });
        return await response.json();
    };
    
    const postData = async (body) => {
        const response = await fetch(API_URL, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': `Bearer ${token}`
            },
            body: JSON.stringify(body)
        });
        return await response.json();
    };

    // --- Content Loaders ---
    const loadTabContent = (targetId) => {
        switch (targetId) {
            case 'users-content': loadUsers(); break;
            case 'verifications-content': loadUserVerifications(); break;
            case 'car-verifications-content': loadCarVerifications(); break;
            case 'trips-content': loadTrips(); break;
            case 'queries-content': loadQueries(); break;
        }
    };
    
    const loadUsers = async () => {
        const body = document.getElementById('users-table-body');
        body.innerHTML = '<tr><td colspan="5">Loading...</td></tr>';
        const result = await fetchData('get_users');
        body.innerHTML = '';
        if (result.success && result.data.length > 0) {
            result.data.forEach(u => {
                body.innerHTML += `
                    <tr>
                        <td>${u.name}</td>
                        <td>${u.email}</td>
                        <td>
                            <select class="role-select" data-user-id="${u.id}" ${user.role !== 'admin' ? 'disabled' : ''}>
                                <option value="rider" ${u.role === 'rider' ? 'selected' : ''}>Rider</option>
                                <option value="driver" ${u.role === 'driver' ? 'selected' : ''}>Driver</option>
                                <option value="promover" ${u.role === 'promover' ? 'selected' : ''}>Promover</option>
                                <option value="staff" ${u.role === 'staff' ? 'selected' : ''}>Staff</option>
                                <option value="admin" ${u.role === 'admin' ? 'selected' : ''}>Admin</option>
                            </select>
                        </td>
                        <td><span class="status-badge status-${u.verification_status}">${u.verification_status}</span></td>
                        <td><button class="btn secondary action-btn">View</button></td>
                    </tr>`;
            });
        } else {
            body.innerHTML = '<tr><td colspan="5">No users found.</td></tr>';
        }
    };
    
    const loadUserVerifications = async () => {
        const body = document.getElementById('verifications-table-body');
        body.innerHTML = '<tr><td colspan="4">Loading...</td></tr>';
        const result = await fetchData('get_user_verifications');
        body.innerHTML = '';
        if (result.success && result.data.length > 0) {
            result.data.forEach(item => {
                body.innerHTML += `
                    <tr>
                        <td>${item.user_name} (${item.user_email})</td>
                        <td>${item.document_type.toUpperCase()}</td>
                        <td>${item.uploaded_at}</td>
                        <td>
                            <a href="${item.file_path}" target="_blank" class="btn secondary action-btn">View</a>
                            <button class="btn primary action-btn verification-action" data-id="${item.id}" data-type="user" data-action="approve">Approve</button>
                            <button class="btn danger action-btn verification-action" data-id="${item.id}" data-type="user" data-action="reject">Reject</button>
                        </td>
                    </tr>`;
            });
        } else {
             body.innerHTML = '<tr><td colspan="4">No pending user verifications.</td></tr>';
        }
    };
    
    const loadCarVerifications = async () => {
        const body = document.getElementById('car-verifications-table-body');
        body.innerHTML = '<tr><td colspan="4">Loading...</td></tr>';
        const result = await fetchData('get_car_verifications');
        body.innerHTML = '';
        if (result.success && result.data.length > 0) {
            result.data.forEach(car => {
                body.innerHTML += `
                    <tr>
                        <td>${car.driver_name}</td>
                        <td>${car.make} ${car.model} (${car.year})</td>
                        <td>${car.registration_number}</td>
                        <td>
                            <a href="#" class="btn secondary action-btn">View Docs</a>
                            <button class="btn primary action-btn verification-action" data-id="${car.id}" data-type="car" data-action="approve">Approve</button>
                            <button class="btn danger action-btn verification-action" data-id="${car.id}" data-type="car" data-action="reject">Reject</button>
                        </td>
                    </tr>`;
            });
        } else {
             body.innerHTML = '<tr><td colspan="4">No pending car verifications.</td></tr>';
        }
    };
    
    const loadTrips = async () => {
        const body = document.getElementById('trips-table-body');
        body.innerHTML = '<tr><td colspan="8">Loading...</td></tr>';
        const result = await fetchData('get_trips');
        body.innerHTML = '';
         if (result.success && result.data.length > 0) {
            result.data.forEach(trip => {
                body.innerHTML += `
                <tr>
                    <td>${trip.id}</td>
                    <td>${trip.driver_name}</td>
                    <td>${trip.origin} &rarr; ${trip.destination}</td>
                    <td>${trip.departure_time}</td>
                    <td>${trip.riders_count} / ${trip.available_seats}</td>
                    <td><span class="status-badge status-${trip.status}">${trip.status}</span></td>
                    <td>R ${trip.total_trip_price}</td>
                    <td><button class="btn danger action-btn">Cancel</button></td>
                </tr>`;
            });
        } else {
            body.innerHTML = '<tr><td colspan="8">No trips found.</td></tr>';
        }
    };

    const loadQueries = async () => {
        const body = document.getElementById('queries-table-body');
        body.innerHTML = '<tr><td colspan="5">Loading...</td></tr>';
        const result = await fetchData('get_queries');
        body.innerHTML = '';
         if (result.success && result.data.length > 0) {
            result.data.forEach(q => {
                body.innerHTML += `
                <tr>
                    <td>${q.user_name}</td>
                    <td>${q.subject}</td>
                    <td>${q.created_at}</td>
                    <td><span class="status-badge status-${q.status}">${q.status}</span></td>
                    <td>
                        <button class="btn secondary action-btn">View</button>
                        <button class="btn primary action-btn">Close</button>
                    </td>
                </tr>`;
            });
        } else {
            body.innerHTML = '<tr><td colspan="5">No support queries found.</td></tr>';
        }
    };

    // --- Action Handlers ---
    
    // Role change
    document.getElementById('users-table-body').addEventListener('change', async (e) => {
        if (e.target.classList.contains('role-select')) {
            const userId = e.target.dataset.userId;
            const newRole = e.target.value;
            
            const result = await postData({ action: 'update_user_role', user_id: userId, role: newRole });
            if (!result.success) {
                alert('Failed to update role: ' + result.message);
                loadUsers(); // Revert on failure
            } else {
                alert('Role updated successfully.');
            }
        }
    });
    
    // Verification actions
    document.getElementById('verifications-table-body').addEventListener('click', (e) => handleVerificationClick(e));
    document.getElementById('car-verifications-table-body').addEventListener('click', (e) => handleVerificationClick(e));

    const handleVerificationClick = async (e) => {
        if (e.target.classList.contains('verification-action')) {
            const id = e.target.dataset.id;
            const type = e.target.dataset.type; // 'user' or 'car'
            const status = e.target.dataset.action; // 'approve' or 'reject'
            
            const action = type === 'user' ? 'update_user_verification' : 'update_car_verification';
            
            const result = await postData({ action, id, status });
            if (result.success) {
                alert(`Verification ${status}ed.`);
                if (type === 'user') loadUserVerifications();
                if (type === 'car') loadCarVerifications();
            } else {
                alert('Action failed: ' + result.message);
            }
        }
    };

    // --- Initial Load ---
    loadUsers();
});