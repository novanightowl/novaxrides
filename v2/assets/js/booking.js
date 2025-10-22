/**
 * File: booking.js
 * Purpose: Handles all booking-related flows.
 * UPDATED:
 * - Implemented dynamic room item list creation on book_move.html.
 * - Updated item collection logic on book_move.html form submission.
 */

document.addEventListener('DOMContentLoaded', () => {
    const API_URL = 'api/trips.php';
    const VEHICLE_API_URL = 'api/vehicles.php';
    const token = localStorage.getItem('token');

    // --- Helper to ensure user is logged in ---
    const requireAuth = () => {
        /* // Commented out for testing
        if (!token) {
            window.location.href = 'login.html';
            return false;
        }
        */
        return true; // Always allow for testing
    };

    // --- Helper to fetch data ---
    const fetchData = async (action, params = {}, customApi = API_URL) => {
        const query = new URLSearchParams({ action, ...params }).toString();
        const response = await fetch(`${customApi}?${query}`, {
             headers: { 'Authorization': `Bearer ${token}` }
        });
        return await response.json();
    };

    // --- Helper to post data ---
     const postData = async (body, customApi = API_URL) => {
        const response = await fetch(customApi, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': `Bearer ${token}`
            },
            body: JSON.stringify(body)
        });
        return await response.json();
    };

    // --- Post a Trip (Route) Page ---
    // (Code remains the same as previous version - includes cost estimate logic)
    const postTripForm = document.getElementById('post-trip-form');
    if (postTripForm) {
        if (!requireAuth()) return;

        const user = JSON.parse(localStorage.getItem('user'));
        const postTripBtn = document.getElementById('post-trip-btn');
        const vehicleSelect = document.getElementById('vehicle');
        const costInputs = document.querySelectorAll('.cost-input'); // Select all inputs that trigger cost calculation

        const loadVehicles = async () => { /* ... load vehicle logic ... */
             const result = await fetchData('get_my_vehicles', {}, VEHICLE_API_URL);
            if (result.success && result.vehicles.length > 0) {
                vehicleSelect.innerHTML = '<option value="">Select a verified vehicle</option>';
                let hasVerifiedVehicle = false;
                result.vehicles.forEach(v => {
                    if (v.verification_status === 'approved') {
                        vehicleSelect.innerHTML += `<option value="${v.id}" data-consumption="${v.consumption_l_per_100km}">${v.make} ${v.model} (${v.year}) - ${v.registration_number}</option>`;
                        hasVerifiedVehicle = true;
                    }
                });
                if (!hasVerifiedVehicle) {
                    vehicleSelect.innerHTML = '<option value="">No verified vehicles found</option>';
                    postTripBtn.disabled = true;
                } else {
                     postTripBtn.disabled = false;
                }
            } else {
                 vehicleSelect.innerHTML = '<option value="">Please add & verify a vehicle first</option>';
                 postTripBtn.disabled = true;
            }
             getCostEstimate();
        };

        if (!user || user.verification_status !== 'verified') { // Check if user exists too
            document.getElementById('verification-banner').style.display = 'block';
            postTripBtn.disabled = true;
            postTripBtn.style.backgroundColor = '#ccc';
        } else {
            loadVehicles();
        }

        const costPreviewBox = document.getElementById('cost-preview-details');
        const costLoader = document.getElementById('cost-preview-loader');
        const previewFillNote = document.getElementById('preview-fill-note');

        const getCostEstimate = async () => { /* ... cost estimate logic ... */
            const selectedOption = vehicleSelect.options[vehicleSelect.selectedIndex];
            const consumption = selectedOption ? selectedOption.dataset.consumption : null;

            const estimateData = {
                action: 'estimate_trip_cost',
                origin: document.getElementById('origin').value,
                destination: document.getElementById('destination').value,
                fuel_consumption: consumption,
                toll_cost: document.getElementById('tolls').value,
                bus_fare_cap: document.getElementById('bus-fare').value,
                seats_offered: document.getElementById('available-seats').value,
                vehicle_id: vehicleSelect.value
            };

            const isReady = estimateData.origin && estimateData.destination && estimateData.fuel_consumption && estimateData.toll_cost && estimateData.bus_fare_cap && estimateData.vehicle_id;

             // Ensure elements exist before manipulating
            const breakdownList = costPreviewBox.querySelector('.breakdown-list');
            const capNote = document.getElementById('preview-cap-note');
            const capLi = document.getElementById('preview-cap-li');

            if (!breakdownList || !previewFillNote || !capNote || !capLi) {
                console.error("Cost preview elements not found!");
                return;
            }


            if (!isReady) {
                breakdownList.style.display = 'none';
                previewFillNote.style.display = 'block';
                return;
            }

            costLoader.style.display = 'block';
            breakdownList.style.display = 'none';
            previewFillNote.style.display = 'none';
            capNote.style.display = 'none'; // Hide cap note initially

            const result = await postData(estimateData);

            costLoader.style.display = 'none';
            breakdownList.style.display = 'block';

            if (result.success) {
                const breakdown = result.breakdown;
                document.getElementById('preview-fuel').textContent = `R ${breakdown.driver_costs.fuel_cost.toFixed(2)}`;
                document.getElementById('preview-wear').textContent = `R ${breakdown.driver_costs.variable_cost.toFixed(2)}`;
                document.getElementById('preview-time').textContent = `R ${breakdown.driver_costs.driver_time_cost.toFixed(2)}`;
                document.getElementById('preview-tolls').textContent = `R ${(breakdown.driver_costs.toll_cost / breakdown.inputs.seats_offered).toFixed(2)}`;
                document.getElementById('preview-base').textContent = `R ${((breakdown.inputs.base_trip_fee || 0) / breakdown.inputs.seats_offered).toFixed(2)}`;
                document.getElementById('preview-subtotal').textContent = `R ${breakdown.cost_per_seat_ask.toFixed(2)}`; // Driver's ask before cap
                document.getElementById('preview-driver-receive').textContent = `R ${breakdown.base_price_per_passenger.toFixed(2)}`;
                document.getElementById('preview-platform').textContent = `R ${breakdown.platform_fee_per_passenger.toFixed(2)}`;
                document.getElementById('preview-total').textContent = `R ${breakdown.final_total_price_per_passenger.toFixed(2)}`;

                if (breakdown.is_capped) {
                    capLi.style.display = 'flex';
                    document.getElementById('preview-cap').textContent = `R ${breakdown.bus_fare_cap.toFixed(2)}`;
                    capNote.style.display = 'block';
                } else {
                     capLi.style.display = 'none';
                }
            } else {
                 // Display error within the details section
                 costPreviewBox.innerHTML = `<p style="color: var(--danger);">Could not calculate: ${result.message}</p>`;
                 previewFillNote.style.display = 'none'; // Ensure fill note is hidden on error
            }
        };

        costInputs.forEach(input => input.addEventListener('change', getCostEstimate));

        postTripForm.addEventListener('submit', async (e) => { /* ... form submit logic ... */
            e.preventDefault();

            const tripData = {
                action: 'post_trip',
                origin: document.getElementById('origin').value,
                destination: document.getElementById('destination').value,
                departure_date: document.getElementById('departure-date').value,
                departure_time: document.getElementById('departure-time').value,
                available_seats: document.getElementById('available-seats').value,
                vehicle_id: document.getElementById('vehicle').value,
                tolls: document.getElementById('tolls').value,
                bus_fare: document.getElementById('bus-fare').value,
                notes: document.getElementById('trip-notes').value
            };

            if(!tripData.vehicle_id) { showMessage("Please select a verified vehicle.", "error"); return; }
            if(!tripData.tolls || !tripData.bus_fare) { showMessage("Please enter Tolls and Bus Fare values.", "error"); return; }

            const postBtn = document.getElementById('post-trip-btn');
            postBtn.disabled = true; postBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Posting...';

            const result = await postData(tripData);

            postBtn.disabled = false; postBtn.innerHTML = '<i class="fas fa-paper-plane"></i> Post Route';

            if (result.success) { showMessage('Route posted successfully!', 'success'); setTimeout(() => window.location.href = 'driver_dashboard.html', 2000); }
            else { showMessage(result.message || 'Failed to post route.', 'error'); }
        });

        function showMessage(message, type = 'error') { /* ... show message function ... */
             const messageEl = document.getElementById('form-message');
            if (messageEl) {
                messageEl.textContent = message; messageEl.className = type; messageEl.style.display = 'block';
            }
        };
    }

    // --- Rider Dashboard: Load Ride Requests ---
    // (Code remains the same)
    const rideRequestsList = document.getElementById('ride-requests-list');
    if (rideRequestsList) { /* ... load requests logic ... */
        if (!requireAuth()) return;
        const loadRequests = async () => {
            const result = await fetchData('get_my_ride_requests');
            if (result.success && result.requests.length > 0) {
                rideRequestsList.innerHTML = '';
                result.requests.forEach(req => {
                    let actionBtn = '';
                    if (req.status === 'confirmed') { actionBtn = `<a href="book_ride.html?request_id=${req.id}" class="btn primary action-btn">Confirm & Pay (R ${parseFloat(req.total_price).toFixed(2)})</a>`; }
                    else if (req.status === 'pending') { actionBtn = `<button class="btn secondary action-btn" disabled>Searching...</button>`; }
                    else if (req.status === 'paid') { actionBtn = `<span class="status-badge status-paid">Paid</span>`; }
                    else { actionBtn = `<span class="status-badge status-${req.status}">${req.status}</span>`; }
                    rideRequestsList.innerHTML += `<tr><td>${req.origin} &rarr; ${req.destination}</td><td>${req.departure_time}</td><td><span class="status-badge status-${req.status}">${req.status}</span></td><td>${actionBtn}</td></tr>`;
                });
            } else { rideRequestsList.innerHTML = '<tr><td colspan="4">You have not made any ride requests.</td></tr>'; }
        };
        loadRequests();
    }

    // --- Driver Dashboard: Load Data ---
    // (Code remains the same)
    const incomingRequestsList = document.getElementById('incoming-requests-list');
    const postedRoutesList = document.getElementById('posted-routes-list');
    if (incomingRequestsList && postedRoutesList) { /* ... load routes & requests logic ... */
         if (!requireAuth()) return;
        const loadPostedRoutes = async () => { /* ... load routes ... */
            const result = await fetchData('get_my_posted_routes');
            if (result.success && result.routes.length > 0) {
                postedRoutesList.innerHTML = '';
                result.routes.forEach(route => { postedRoutesList.innerHTML += `<tr><td>${route.origin} &rarr; ${route.destination}</td><td>${route.departure_time}</td><td>${route.available_seats}</td><td><span class="status-badge status-${route.status}">${route.status}</span></td></tr>`; });
            } else { postedRoutesList.innerHTML = '<tr><td colspan="4">You have not posted any routes.</td></tr>'; }
        };
        const loadIncomingRequests = async () => { /* ... load incoming requests ... */
             const result = await fetchData('get_incoming_ride_requests');
             if (result.success && result.requests.length > 0) {
                incomingRequestsList.innerHTML = '';
                result.requests.forEach(req => { incomingRequestsList.innerHTML += `<tr><td>${req.rider_name} <span class="rating">(<i class="fas fa-star"></i> ${req.rider_rating})</span></td><td>${req.origin} &rarr; ${req.destination}</td><td>${req.departure_time}</td><td><button class="btn primary action-btn accept-btn" data-id="${req.id}">Accept</button><button class="btn danger action-btn decline-btn" data-id="${req.id}">Decline</button></td></tr>`; });
            } else { incomingRequestsList.innerHTML = '<tr><td colspan="4">No matching ride requests found.</td></tr>'; }
        };
        loadPostedRoutes(); loadIncomingRequests();
        incomingRequestsList.addEventListener('click', async (e) => { /* ... accept/decline logic ... */
             if (!e.target.dataset.id) return;
            const requestId = e.target.dataset.id; let action = '';
            if (e.target.classList.contains('accept-btn')) action = 'accept_ride_request';
            if (e.target.classList.contains('decline-btn')) action = 'decline_ride_request';
            if(action) {
                e.target.disabled = true; e.target.textContent = '...';
                const result = await postData({ action, request_id: requestId });
                if(result.success) { loadPostedRoutes(); loadIncomingRequests(); }
                else { alert(result.message || 'Action failed.'); e.target.disabled = false; e.target.textContent = action === 'accept_ride_request' ? 'Accept' : 'Decline'; }
            }
        });
    }

    // --- Book Ride (Confirmation) Page ---
    // (Code remains the same, displays detailed breakdown)
    if (window.location.pathname.endsWith('book_ride.html')) { /* ... fetch & display confirmation details ... */
         if (!requireAuth()) return;
        const urlParams = new URLSearchParams(window.location.search); const requestId = urlParams.get('request_id');
        if (!requestId) { document.querySelector('.booking-details-container').innerHTML = '<h1>Error: No request ID provided.</h1>'; return; }
        const fetchConfirmationDetails = async () => {
            const result = await fetchData('get_ride_confirmation_details', { request_id: requestId });
            if (result.success) {
                const details = result.details;
                document.getElementById('trip-origin').textContent = details.origin; document.getElementById('trip-destination').textContent = details.destination;
                const [date, time] = details.departure_time.split(' '); document.getElementById('trip-date').textContent = date; document.getElementById('trip-time').textContent = time.substring(0, 5);
                document.getElementById('driver-name').textContent = details.driver_name; document.getElementById('driver-rating').textContent = details.driver_rating || 'N/A';
                document.getElementById('vehicle-info').textContent = `${details.vehicle_make} ${details.vehicle_model} (${details.vehicle_year})`;
                const costs = details.cost_breakdown; const driverCosts = costs.driver_costs || {}; const inputs = costs.inputs || {}; const seats = inputs.seats_offered || 1;
                document.getElementById('cost-fuel').textContent = `R ${(driverCosts.fuel_cost / seats).toFixed(2)}`; document.getElementById('cost-wear').textContent = `R ${(driverCosts.variable_cost / seats).toFixed(2)}`;
                document.getElementById('cost-time').textContent = `R ${(driverCosts.driver_time_cost / seats).toFixed(2)}`; document.getElementById('cost-tolls').textContent = `R ${(driverCosts.toll_cost / seats).toFixed(2)}`;
                document.getElementById('cost-base').textContent = `R ${((inputs.base_trip_fee || 0) / seats).toFixed(2)}`; document.getElementById('cost-driver-receive').textContent = `R ${costs.base_price_per_passenger.toFixed(2)}`;
                document.getElementById('cost-platform').textContent = `R ${costs.platform_fee_per_passenger.toFixed(2)}`; document.getElementById('cost-total').textContent = `R ${costs.final_total_price_per_passenger.toFixed(2)}`;
                sessionStorage.setItem('bookingDetails', JSON.stringify({ type: 'ride', requestId: details.id, description: `Ride from ${details.origin} to ${details.destination}`, amount: costs.final_total_price_per_passenger }));
            } else { document.querySelector('.booking-details-container').innerHTML = `<h1>Error fetching details: ${result.message}</h1><p>Please go back to your dashboard.</p>`; }
        };
        fetchConfirmationDetails();
        document.getElementById('confirm-and-pay-btn').addEventListener('click', () => { window.location.href = 'payment.html'; });
    }

    // --- Book a Move Page ---
    const bookMoveForm = document.getElementById('book-move-form');
    if (bookMoveForm) {
        if (!requireAuth()) return;

        const vehicleOptions = document.querySelectorAll('.option-card');
        const vehicleTypeInput = document.getElementById('vehicle-type');
        const loadingHelpCheckbox = document.getElementById('loading-help');
        const roomSelect = document.getElementById('room-select');
        const itemsContainer = document.getElementById('room-items-container'); // Container for room lists
        const timeInput = document.getElementById('move-time');
        const asapCheckbox = document.getElementById('move-asap');

        // Cost update function (remains the same)
        const updateMoveCost = () => { /* ... update cost logic ... */
            const vehicleType = vehicleTypeInput.value;
            const needsLoadingHelp = loadingHelpCheckbox.checked;
            if (!vehicleType) return; // Don't calculate without a vehicle
            const costs = calculateMoveCost(vehicleType, needsLoadingHelp); // Assumes calculator.js exists
            document.getElementById('vehicle-fee').textContent = `R ${costs.vehicleFee.toFixed(2)}`;
            document.getElementById('loading-fee').textContent = `R ${costs.loadingFee.toFixed(2)}`;
            document.getElementById('move-service-fee').textContent = `R ${costs.serviceFee.toFixed(2)}`;
            document.getElementById('move-total-price').textContent = `R ${costs.total.toFixed(2)}`;
        };

        // Vehicle selection (remains the same)
        vehicleOptions.forEach(option => { /* ... vehicle select logic ... */
             option.addEventListener('click', () => {
                vehicleOptions.forEach(opt => opt.classList.remove('selected'));
                option.classList.add('selected');
                vehicleTypeInput.value = option.dataset.value;
                updateMoveCost();
            });
        });
        loadingHelpCheckbox.addEventListener('change', updateMoveCost);

        // ASAP checkbox logic (remains the same)
        asapCheckbox.addEventListener('change', () => { /* ... asap logic ... */
             timeInput.disabled = asapCheckbox.checked;
            if(asapCheckbox.checked) timeInput.value = '';
        });

        // --- UPDATED: Dynamic item list logic ---
        roomSelect.addEventListener('change', () => {
            const roomName = roomSelect.value;
            if (!roomName) return;

            // Check if this room's input already exists
            const existingInputId = `items-input-${roomName.replace(/\s+/g, '-')}`; // Create a unique ID
            if (document.getElementById(existingInputId)) {
                // Optionally focus the existing input
                document.getElementById(existingInputId).focus();
                roomSelect.value = ''; // Reset dropdown
                return;
            }

            // Create the HTML for the room's item list input
            const itemGroup = document.createElement('div');
            itemGroup.className = 'input-group item-list-group'; // Use existing styles
            itemGroup.innerHTML = `
                <label for="${existingInputId}">${roomName} Items:</label>
                <input type="text"
                       id="${existingInputId}"
                       data-room="${roomName}"
                       placeholder="List items, separated by commas (e.g., Bed, Desk, 3 Boxes)"
                       class="item-list-input">
                <button type="button" class="btn danger action-btn remove-room-btn" data-room-id="${existingInputId}" style="width: auto; margin-top: 5px; font-size: 0.8em;">Remove ${roomName}</button>
            `;

            itemsContainer.appendChild(itemGroup); // Append the new group
            roomSelect.value = ''; // Reset dropdown
        });

        // Add event listener for removing room sections
        itemsContainer.addEventListener('click', (e) => {
             if (e.target.classList.contains('remove-room-btn')) {
                 const inputIdToRemove = e.target.dataset.roomId;
                 const groupToRemove = document.getElementById(inputIdToRemove)?.closest('.item-list-group');
                 if (groupToRemove) {
                     groupToRemove.remove();
                 }
             }
        });
        // --- End Updated Item List Logic ---


        // --- UPDATED: Form submission logic to collect items correctly ---
        bookMoveForm.addEventListener('submit', (e) => {
            e.preventDefault();
            if (!vehicleTypeInput.value) {
                alert('Please select a vehicle size.'); return;
            }

            // Collect items from all dynamically added inputs
            const items = [];
            document.querySelectorAll('#room-items-container .item-list-input').forEach(input => {
                if (input.value.trim() !== '') {
                    items.push({
                        room: input.dataset.room, // Get room name from data attribute
                        list: input.value.trim()  // Get the item list string
                    });
                }
            });

            const moveDetails = {
                type: 'promover',
                origin: document.getElementById('move-origin').value,
                destination: document.getElementById('move-destination').value,
                date: document.getElementById('move-date').value,
                time: asapCheckbox.checked ? 'ASAP' : document.getElementById('move-time').value,
                vehicleType: vehicleTypeInput.value,
                needsLoadingHelp: loadingHelpCheckbox.checked,
                items: items, // Updated items array
                costs: calculateMoveCost(vehicleTypeInput.value, loadingHelpCheckbox.checked) // Assumes calculator.js exists
            };

            sessionStorage.setItem('moveDetails', JSON.stringify(moveDetails));
            window.location.href = 'moving_details.html';
        });
        // --- End Updated Form Submission ---
    }

    // --- Moving Details Confirmation Page ---
    // (Code remains the same)
    if (window.location.pathname.endsWith('moving_details.html')) { /* ... moving details confirmation logic ... */
        const moveDetails = JSON.parse(sessionStorage.getItem('moveDetails'));
        if (!moveDetails) { window.location.href = 'book_move.html'; return; }
        document.getElementById('move-origin-summary').textContent = moveDetails.origin; document.getElementById('move-destination-summary').textContent = moveDetails.destination;
        document.getElementById('move-date-summary').textContent = `${moveDetails.date} @ ${moveDetails.time}`; document.getElementById('move-vehicle-summary').textContent = moveDetails.vehicleType.charAt(0).toUpperCase() + moveDetails.vehicleType.slice(1);
        document.getElementById('move-loading-summary').textContent = moveDetails.needsLoadingHelp ? 'Yes' : 'No';
        const costList = document.getElementById('cost-breakdown-summary');
        costList.innerHTML = `<li><span>Vehicle Fee:</span> <span>R ${moveDetails.costs.vehicleFee.toFixed(2)}</span></li><li><span>Loading Help:</span> <span>R ${moveDetails.costs.loadingFee.toFixed(2)}</span></li><li><span>Service Fee:</span> <span>R ${moveDetails.costs.serviceFee.toFixed(2)}</span></li><li class="total"><span>Total Price:</span> <span>R ${moveDetails.costs.total.toFixed(2)}</span></li>`;
        const itemListSummary = document.getElementById('item-list-summary');
        if(moveDetails.items && moveDetails.items.length > 0) { let itemHtml = '<ul>'; moveDetails.items.forEach(item => { itemHtml += `<li><strong>${item.room}:</strong> ${item.list}</li>`; }); itemHtml += '</ul>'; itemListSummary.insertAdjacentHTML('beforeend', itemHtml); }
        else { itemListSummary.innerHTML = '<h4>No items listed.</h4>'; }
        document.getElementById('confirm-move-btn').addEventListener('click', () => {
            let user = JSON.parse(localStorage.getItem('user')); // Use let
             // Create dummy if testing
            if (!user) user = { verification_status: "not_verified"};
            if (user.verification_status !== 'verified') { alert("You must complete account verification before booking."); window.location.href = 'verification.html'; return; }
            sessionStorage.setItem('bookingDetails', JSON.stringify({ type: 'promover', description: `Promover service from ${moveDetails.origin}`, amount: moveDetails.costs.total, details: moveDetails }));
            window.location.href = 'payment.html';
        });
    }
});