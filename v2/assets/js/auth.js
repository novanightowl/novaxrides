/**
 * File: auth.js
 * Purpose: Handles user authentication (signup, login), onboarding, and verification processes.
 * UPDATED: Handles verification status UI on verification.html. Corrected scope error. Login checks commented out for testing.
 */

document.addEventListener('DOMContentLoaded', () => {
    const API_URL = 'api/auth.php';
    const signupForm = document.getElementById('signup-form');
    const loginForm = document.getElementById('login-form');
    const roleCards = document.querySelectorAll('.role-card');
    const riderDocsForm = document.getElementById('rider-docs-form');
    const driverDocsForm = document.getElementById('driver-docs-form');

    const showMessage = (message, type = 'error') => {
        const messageEl = document.getElementById('form-message');
        if (messageEl) {
            messageEl.textContent = message;
            messageEl.className = type; // 'error' or 'success'
            messageEl.style.display = 'block';
        }
    };

    // --- Signup Handler ---
    if (signupForm) {
        signupForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const name = document.getElementById('fullname').value;
            const email = document.getElementById('email').value;
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm-password').value;

            if (password !== confirmPassword) {
                return showMessage("Passwords do not match.");
            }
            if (password.length < 8) {
                return showMessage("Password must be at least 8 characters long.");
            }

            const response = await fetch(API_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'signup', name, email, password })
            });

            const result = await response.json();
            if (result.success) {
                showMessage("Signup successful! Please log in.", 'success');
                setTimeout(() => window.location.href = 'login.html', 2000);
            } else {
                showMessage(result.message || "An error occurred during signup.");
            }
        });
    }

    // --- Login Handler ---
    if (loginForm) {
        loginForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const email = document.getElementById('email').value;
            const password = document.getElementById('password').value;

            const response = await fetch(API_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'login', email, password })
            });

            const result = await response.json();
            if (result.success) {
                localStorage.setItem('token', result.token);
                // Store a default user object if testing without login
                const userToStore = result.user || { id: 0, name: "Test User", email: email, role: null, verification_status: "not_verified" };
                localStorage.setItem('user', JSON.stringify(userToStore));


                // Redirect based on whether they have chosen a role
                if (userToStore.role) {
                    const dashboardUrl = userToStore.role === 'driver' || userToStore.role === 'promover' ? 'driver_dashboard.html' : 'rider_dashboard.html';
                    window.location.href = dashboardUrl;
                } else {
                    window.location.href = 'onboarding.html';
                }
            } else {
                showMessage(result.message || "Invalid email or password.");
            }
        });
    }

    // --- Onboarding Role Selection ---
    if (roleCards.length > 0) {
        roleCards.forEach(card => {
            card.addEventListener('click', async () => {
                const role = card.dataset.role;
                const token = localStorage.getItem('token');

                // --- Login Check Commented Out for Testing ---
                /*
                if (!token) {
                    return window.location.href = 'login.html';
                }
                */
                // --- End Login Check Comment ---

                // Simulate API call locally if no token for testing
                if (!token) {
                     // Update user in local storage (simulate success)
                    let user = JSON.parse(localStorage.getItem('user'));
                    if (!user) user = { id: 0, name: "Test User", email: "test@test.com", role: null, verification_status: "not_verified" }; // Create dummy user if needed
                    user.role = role;
                    localStorage.setItem('user', JSON.stringify(user));
                    console.log("Simulated role set for testing:", user);
                    window.location.href = 'verification.html'; // Redirect anyway
                    return; // Stop execution here for simulation
                }

                // Actual API call if token exists
                const response = await fetch(API_URL, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Authorization': `Bearer ${token}`
                    },
                    body: JSON.stringify({ action: 'set_role', role })
                });

                const result = await response.json();
                if (result.success) {
                    // Update user in local storage
                    const user = JSON.parse(localStorage.getItem('user'));
                    user.role = role;
                    localStorage.setItem('user', JSON.stringify(user));

                    // Redirect to verification to complete profile
                    window.location.href = 'verification.html';
                } else {
                    alert(result.message || 'Could not set role.');
                }
            });
        });
    }

    // --- Verification Page Logic ---
    if (window.location.pathname.endsWith('verification.html')) {
        let user = JSON.parse(localStorage.getItem('user'));

        // --- User Check Commented Out for Testing ---
        /*
        if (!user) {
            window.location.href = 'login.html';
            return;
        }
        */
        // --- End User Check Comment ---

        // Create a dummy user if none exists (for testing without login)
        if (!user) {
            user = { id: 0, name: "Test User", email: "test@test.com", role: "rider", verification_status: "not_verified" }; // Default dummy user
            localStorage.setItem('user', JSON.stringify(user)); // Save dummy user for consistency
             console.warn("Auth.js: No user found in localStorage for verification page. Using dummy user for testing.");
        }


        const statusText = document.getElementById('status-text');
        const statusDesc = document.getElementById('status-description');
        const riderForm = document.getElementById('rider-verification-form');
        const driverForm = document.getElementById('driver-verification-form');

        // Ensure elements exist before proceeding
        if (statusText && statusDesc && riderForm && driverForm) {
            // Update UI based on user's current status and role
            const status = user.verification_status;
            statusText.textContent = status.replace('_', ' ').replace(/\b\w/g, l => l.toUpperCase());
            statusText.className = `status-${status}`; // Apply class for styling

            switch(status) {
                case 'verified':
                    statusDesc.textContent = "Your account is fully verified. Thank you!";
                    riderForm.style.display = 'none';
                    driverForm.style.display = 'none';
                    break;
                case 'pending':
                    statusDesc.textContent = "Your documents are under review. This usually takes 24-48 hours.";
                    riderForm.style.display = 'none';
                    driverForm.style.display = 'none';
                    break;
                case 'rejected':
                    statusDesc.textContent = "Your previous submission was rejected. Please re-upload clear documents.";
                    // Show relevant forms based on role
                    if (user.role === 'driver' || user.role === 'promover') {
                        driverForm.style.display = 'block';
                    } else {
                         riderForm.style.display = 'block'; // Show rider form if rejected as rider
                    }
                    break;
                default: // not_verified
                    statusDesc.textContent = "Please upload the required documents to use our services.";
                    // Show relevant forms based on role
                     riderForm.style.display = 'block'; // Always show rider form initially
                    if (user.role === 'driver' || user.role === 'promover') {
                        driverForm.style.display = 'block'; // Also show driver form if they chose that role
                    } else {
                         driverForm.style.display = 'none'; // Hide driver form if just a rider
                    }
                    break;
            }

            if (riderDocsForm) {
                riderDocsForm.addEventListener('submit', (e) => handleDocUpload(e, 'rider'));
            }
            if (driverDocsForm) {
                driverDocsForm.addEventListener('submit', (e) => handleDocUpload(e, 'driver'));
            }
        } else {
             console.error("Auth.js: One or more elements not found on verification page.");
        }
    // **CORRECTED:** Moved the closing brace here, outside the commented block
    }


    // --- Document Upload Handler ---
    async function handleDocUpload(event, type) {
        event.preventDefault();
        const token = localStorage.getItem('token');

        // --- Login Check Commented Out for Testing ---
        /*
        if (!token) return alert('You are not logged in.');
        */
        // --- End Login Check Comment ---

         // Simulate upload if no token (for testing)
        if (!token) {
            alert('Simulating document upload for testing. Status set to pending.');
            const user = JSON.parse(localStorage.getItem('user'));
            user.verification_status = 'pending';
            localStorage.setItem('user', JSON.stringify(user));
            window.location.reload();
            return;
        }

        // Actual upload logic if token exists
        const formData = new FormData();
        formData.append('action', 'upload_docs');

        if (type === 'rider') {
            const idDoc = document.getElementById('id-document').files[0];
            if (!idDoc) return alert('Please select an ID document to upload.');
            formData.append('id_document', idDoc);
            formData.append('doc_type', 'id');
        } else if (type === 'driver') {
            const license = document.getElementById('driver-license').files[0];
            const carPapers = document.getElementById('car-papers').files[0];
            if (!license || !carPapers) return alert('Please select both license and car papers.');
            formData.append('driver_license', license);
            formData.append('car_papers', carPapers);
             formData.append('doc_type', 'driver'); // Might need adjustment based on backend logic (e.g., separate uploads)
        }

        try {
            const response = await fetch(API_URL, {
                method: 'POST',
                headers: { 'Authorization': `Bearer ${token}` }, // No Content-Type for FormData
                body: formData
            });

            const result = await response.json();
            if (result.success) {
                alert('Documents uploaded successfully! They are now pending review.');
                // Update user status in localStorage and refresh page
                const user = JSON.parse(localStorage.getItem('user'));
                user.verification_status = 'pending';
                localStorage.setItem('user', JSON.stringify(user));
                window.location.reload();
            } else {
                alert(result.message || 'File upload failed.');
            }
        } catch (error) {
            console.error('Upload error:', error);
            alert('An error occurred during upload.');
        }
    }
});