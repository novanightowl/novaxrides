/**
 * File: main.js
 * Purpose: Global JavaScript for the NovaXRides website.
 * UPDATED: Handles new ride request form on index.html.
 */

document.addEventListener('DOMContentLoaded', () => {

    // --- Mobile Navigation ---
    const mobileNavToggle = document.querySelector('.mobile-nav-toggle');
    const mobileNavPanel = document.getElementById('mobileNav');
    const mobileOverlay = document.getElementById('mobileOverlay');
    const closeMobileNav = document.getElementById('closeMobileNav');

    if (mobileNavToggle) {
        mobileNavToggle.addEventListener('click', () => {
            mobileNavPanel.classList.add('active');
            mobileOverlay.classList.add('active');
        });
    }
    if (closeMobileNav) closeMobileNav.addEventListener('click', closeNav);
    if (mobileOverlay) mobileOverlay.addEventListener('click', closeNav);

    function closeNav() {
        mobileNavPanel.classList.remove('active');
        mobileOverlay.classList.remove('active');
    }

    // --- Service Toggle on Homepage ---
    const rideOption = document.getElementById('ride-option');
    const moveOption = document.getElementById('move-option');

    if (rideOption && moveOption) {
        rideOption.addEventListener('click', () => {
             // This is now the default, just ensure it's active
            rideOption.classList.add('active');
            moveOption.classList.remove('active');
        });
        moveOption.addEventListener('click', () => {
            // Redirect to book_move.html for the mover flow
            window.location.href = 'book_move.html';
        });
    }
    
    // --- Homepage Ride Request Form Submission ---
    const rideRequestForm = document.getElementById('ride-request-form');
    if (rideRequestForm) {
        rideRequestForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            
            /*
            const token = localStorage.getItem('token');
            if (!token) {
                window.location.href = 'login.html';
                return;
            }
            
            // Check verification status
            const user = JSON.parse(localStorage.getItem('user'));
            if (user.verification_status !== 'verified') {
                 showMessage('You must be verified to request a ride. Please go to your dashboard to complete verification.', 'error');
                 return;
            }

            */
            const pickup = document.getElementById('pickup-location').value;
            const dropoff = document.getElementById('dropoff-location').value;
            const date = document.getElementById('date').value;
            const time = document.getElementById('time').value;
            const seats = document.getElementById('passengers').value;

            const requestBtn = document.getElementById('request-btn');
            requestBtn.disabled = true;
            requestBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';

            try {
                const response = await fetch('api/trips.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Authorization': `Bearer ${token}`
                    },
                    body: JSON.stringify({
                        action: 'request_ride',
                        origin: pickup,
                        destination: dropoff,
                        departure_time: `${date} ${time}`,
                        seats: seats
                    })
                });

                const result = await response.json();
                
                if (result.success) {
                    showMessage('Ride request submitted! You will be notified on your dashboard when a driver accepts.', 'success');
                    setTimeout(() => window.location.href = 'rider_dashboard.html', 3000);
                } else {
                    showMessage(result.message || 'Failed to submit request.', 'error');
                    requestBtn.disabled = false;
                    requestBtn.innerHTML = '<i class="fas fa-paper-plane"></i> Request Ride';
                }
            } catch (error) {
                showMessage('An error occurred. Please try again.', 'error');
                requestBtn.disabled = false;
                requestBtn.innerHTML = '<i class="fas fa-paper-plane"></i> Request Ride';
            }
        });
    }
    
    // --- Global: Check Login Status ---
    function checkLoginStatus() {
        const token = localStorage.getItem('token');
        const user = JSON.parse(localStorage.getItem('user'));
        
        const profileLink = document.getElementById('profile-nav-link');
        const mobileProfileLink = document.getElementById('mobile-profile-link');
        const loginLink = document.getElementById('login-nav-link');
        const mobileLoginLink = document.getElementById('mobile-login-link');
        const logoutBtn = document.getElementById('logout-btn');

        if (token && user) {
            // User is logged in
            if (profileLink) {
                const dashboardUrl = user.role === 'driver' || user.role === 'promover' ? 'driver_dashboard.html' : 'rider_dashboard.html';
                profileLink.href = dashboardUrl;
                mobileProfileLink.href = dashboardUrl;
                
                profileLink.style.display = 'block';
                mobileProfileLink.style.display = 'block';
            }
            if(loginLink) loginLink.style.display = 'none';
            if(mobileLoginLink) mobileLoginLink.style.display = 'none';
            
            // Populate user info on dashboards
            const userNameEl = document.getElementById('user-name');
            const userEmailEl = document.getElementById('user-email');
            const userStatusEl = document.getElementById('user-verification-status');
            if(userNameEl) userNameEl.textContent = user.name;
            if(userEmailEl) userEmailEl.textContent = user.email;
            if(userStatusEl) {
                userStatusEl.textContent = user.verification_status.replace('_', ' ').replace(/\b\w/g, l => l.toUpperCase());
                userStatusEl.className = `status-badge status-${user.verification_status}`;
            }

            // Show verification banner if not verified
            const verificationBanner = document.getElementById('verification-banner');
            if (verificationBanner && user.verification_status !== 'verified') {
                verificationBanner.style.display = 'block';
            }

        } else {
            // User is logged out
            if (profileLink) profileLink.style.display = 'none';
            if (mobileProfileLink) mobileProfileLink.style.display = 'none';
            if (logoutBtn) logoutBtn.style.display = 'none';
        }
    }
    
    // --- Global: Logout functionality ---
    const logoutBtn = document.getElementById('logout-btn');
    if (logoutBtn) {
        logoutBtn.addEventListener('click', (e) => {
            e.preventDefault();
            localStorage.removeItem('token');
            localStorage.removeItem('user');
            window.location.href = 'index.html';
        });
    }
    
    // --- Global: Show Form Message ---
    function showMessage(message, type = 'error') {
        const messageEl = document.getElementById('form-message');
        if (messageEl) {
            messageEl.textContent = message;
            messageEl.className = type; // 'error' or 'success'
            messageEl.style.display = 'block';
        }
    };

    // Run on every page load
    checkLoginStatus();

});