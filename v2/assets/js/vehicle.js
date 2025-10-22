/**
 * File: vehicle.js
 * Purpose: Handles "My Vehicles" page and "Add Vehicle" form logic.
 * UPDATED: Saves fuel_type and consumption_source.
 */

document.addEventListener('DOMContentLoaded', () => {
    const API_URL = 'api/vehicles.php';
    const token = localStorage.getItem('token');

    /*
    if (!token) {
        window.location.href = 'login.html';
        return;
    }
    */
    // --- Helper Functions ---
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
     const fetchData = async (action, params = {}) => {
        const query = new URLSearchParams({ action, ...params }).toString();
        const response = await fetch(`${API_URL}?${query}`, {
             headers: { 'Authorization': `Bearer ${token}` }
        });
        return await response.json();
    };
    function showMessage(message, type = 'error', formId = 'add-vehicle-form') {
        const messageEl = document.querySelector(`#${formId} #form-message`);
        if (messageEl) {
            messageEl.textContent = message;
            messageEl.className = type;
            messageEl.style.display = 'block';
        }
    };


    // --- My Vehicles Page ---
    const vehiclesList = document.getElementById('vehicles-list');
    if (vehiclesList) {
        const loadMyVehicles = async () => {
            vehiclesList.innerHTML = '<tr><td colspan="6">Loading...</td></tr>';
            const result = await fetchData('get_my_vehicles');
            
            if (result.success && result.vehicles.length > 0) {
                vehiclesList.innerHTML = '';
                result.vehicles.forEach(v => {
                    vehiclesList.innerHTML += `
                        <tr>
                            <td><strong>${v.make} ${v.model}</strong> (${v.year})</td>
                            <td>${v.registration_number}</td>
                            <td>${v.fuel_type} (${v.consumption_l_per_100km}L/100km)</td>
                            <td><span class="status-badge status-${v.verification_status}">${v.verification_status}</span></td>
                            <td>
                                <input type="radio" name="active_vehicle" class="set-active-vehicle" 
                                       data-id="${v.id}" ${v.is_active ? 'checked' : ''} 
                                       ${v.verification_status !== 'approved' ? 'disabled' : ''}>
                            </td>
                            <td><button class="btn danger action-btn delete-vehicle" data-id="${v.id}">Delete</button></td>
                        </tr>
                    `;
                });
            } else {
                vehiclesList.innerHTML = '<tr><td colspan="6">No vehicles added yet. <a href="add_vehicle.html">Add one now?</a></td></tr>';
            }
        };
        
        loadMyVehicles();
        
        // Event listener for setting active vehicle
        vehiclesList.addEventListener('change', async (e) => {
            if (e.target.classList.contains('set-active-vehicle')) {
                const vehicleId = e.target.dataset.id;
                const result = await postData({ action: 'set_active_vehicle', vehicle_id: vehicleId });
                if (!result.success) {
                    alert('Failed to set active vehicle: ' + result.message);
                    // Re-load to revert radio button state if failed
                    loadMyVehicles(); 
                } else {
                    // Visually confirm by maybe reloading or just leaving it checked
                    console.log("Active vehicle set successfully");
                }
            }
        });
        
        // Event listener for deleting vehicle
        vehiclesList.addEventListener('click', async (e) => {
            if (e.target.classList.contains('delete-vehicle')) {
                if (!confirm('Are you sure you want to delete this vehicle? This cannot be undone.')) {
                    return;
                }
                const vehicleId = e.target.dataset.id;
                const result = await postData({ action: 'delete_vehicle', vehicle_id: vehicleId });
                 if (result.success) {
                    loadMyVehicles(); // Reload list after deletion
                } else {
                    alert('Failed to delete vehicle: ' + result.message);
                }
            }
        });
    }

    // --- Add Vehicle Page ---
    const addVehicleForm = document.getElementById('add-vehicle-form');
    if (addVehicleForm) {
        const suggestInput = document.getElementById('car-suggest');
        const suggestionsBox = document.getElementById('suggestions-box');
        const consumptionSourceInput = document.getElementById('consumption-source');
        let debounceTimer;
        
        // Suggestion API call
        suggestInput.addEventListener('input', () => {
            clearTimeout(debounceTimer);
            const query = suggestInput.value;
            
            if (query.length < 3) {
                suggestionsBox.innerHTML = '';
                suggestionsBox.style.display = 'none';
                return;
            }
            
            debounceTimer = setTimeout(async () => {
                // Set loading state
                suggestionsBox.innerHTML = '<div class="suggestion-item"><i>Searching...</i></div>';
                suggestionsBox.style.display = 'block';

                const result = await fetchData('suggest_car', { q: query });
                
                suggestionsBox.innerHTML = ''; // Clear loading/previous results
                if (result.success && result.suggestions.length > 0) {
                    result.suggestions.forEach(car => {
                        suggestionsBox.innerHTML += `<div class="suggestion-item" 
                            data-make="${car.make}" 
                            data-model="${car.model}" 
                            data-year="${car.year}"
                            data-variant="${car.variant || ''}"
                            data-fuel="${car.fuel_type || ''}"
                            data-consumption="${car.consumption || ''}">
                            ${car.make} ${car.model} (${car.year}) ${car.variant ? '- '+car.variant : ''}
                        </div>`;
                    });
                    suggestionsBox.style.display = 'block';
                } else {
                    suggestionsBox.innerHTML = '<div class="suggestion-item"><i>No suggestions found.</i></div>';
                    // Keep box open briefly to show message
                    setTimeout(() => { 
                         if(suggestionsBox.innerHTML.includes('No suggestions')) {
                             suggestionsBox.style.display = 'none';
                         }
                     }, 2000);
                }
            }, 300);
        });
        
        // Handle suggestion click
        suggestionsBox.addEventListener('click', (e) => {
            if (e.target.classList.contains('suggestion-item') && e.target.dataset.make) {
                const data = e.target.dataset;
                document.getElementById('make').value = data.make || '';
                document.getElementById('model').value = data.model || '';
                document.getElementById('year').value = data.year || '';
                document.getElementById('variant').value = data.variant || '';
                document.getElementById('fuel-type').value = data.fuel || '';
                document.getElementById('consumption').value = data.consumption || '';
                
                // Mark consumption source as API
                consumptionSourceInput.value = 'api';
                
                suggestionsBox.innerHTML = '';
                suggestionsBox.style.display = 'none';
            }
        });
        
        // Reset consumption source if manually changed
        document.getElementById('consumption').addEventListener('input', () => {
            consumptionSourceInput.value = 'manual';
        });

        // Form submission
        addVehicleForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            
            // TODO: Handle file uploads properly using FormData
            // Example using FormData (requires backend changes to handle files)
            /*
            const formData = new FormData();
            formData.append('action', 'add_vehicle');
            formData.append('make', document.getElementById('make').value);
            // ... append other fields ...
            const photoFiles = document.getElementById('car-photos').files;
            for (let i = 0; i < photoFiles.length; i++) {
                formData.append('car_photos[]', photoFiles[i]);
            }
            
            const response = await fetch(API_URL, {
                method: 'POST',
                headers: { 'Authorization': `Bearer ${token}` }, // NO Content-Type header for FormData
                body: formData
            });
            const result = await response.json();
            */

            // --- JSON Submission (No files for now) ---
             const vehicleData = {
                action: 'add_vehicle',
                make: document.getElementById('make').value,
                model: document.getElementById('model').value,
                year: document.getElementById('year').value,
                variant: document.getElementById('variant').value,
                fuel_type: document.getElementById('fuel-type').value,
                consumption: document.getElementById('consumption').value,
                consumption_source: consumptionSourceInput.value, // Send source
                registration_number: document.getElementById('registration-number').value,
            };
            
            const submitBtn = document.getElementById('add-vehicle-btn');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Adding...';
            
            const result = await postData(vehicleData);
            
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-plus-circle"></i> Add Vehicle';

            if(result.success) {
                showMessage('Vehicle added successfully! It is now pending verification.', 'success');
                setTimeout(() => window.location.href = 'my_vehicles.html', 2000);
            } else {
                showMessage('Error: ' + result.message, 'error');
            }
            // --- End JSON Submission ---
        });
    }
});