/**
 * File: payment.js
 * Purpose: Handles the final payment submission process.
 * UPDATED: Sends `requestId` for rides.
 */

document.addEventListener('DOMContentLoaded', () => {
    const API_URL = 'api/payments.php';
    const paymentForm = document.getElementById('payment-form');
    const bookingDetails = JSON.parse(sessionStorage.getItem('bookingDetails'));
    const token = localStorage.getItem('token');

    /*
    if (!token) {
        window.location.href = 'login.html';
        return;
    }
    */

    if (!bookingDetails) {
        document.querySelector('.page-form-container').innerHTML = '<h1>Error: No booking details found. Please start again.</h1>';
        return;
    }

    // --- Populate Payment Summary ---
    const summaryEl = document.getElementById('booking-summary');
    const costBreakdownEl = document.getElementById('payment-cost-breakdown');
    
    summaryEl.innerHTML = `<p>${bookingDetails.description}</p>`;
    costBreakdownEl.innerHTML = `
        <li class="total">
            <span>Total to Pay:</span>
            <span>${bookingDetails.amount.toFixed(2)}</span>
        </li>`;
    document.getElementById('pay-now-btn').textContent = `Pay ${bookingDetails.amount.toFixed(2)}`;

    // --- Payment Form Submission ---
    if (paymentForm) {
        paymentForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const payButton = document.getElementById('pay-now-btn');
            payButton.disabled = true;
            payButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
            
            // In a real app, you would use a library like Stripe.js to create a secure payment token.
            // We will simulate this by sending card details directly (NOT for production).
            const paymentData = {
                action: 'process_payment',
                bookingDetails: bookingDetails, // This now contains `requestId` if it's a ride
                paymentMethod: { // This is a mock payment token
                    cardName: document.getElementById('card-name').value,
                    cardNumber: document.getElementById('card-number').value,
                    cardExpiry: document.getElementById('card-expiry').value,
                    cardCvc: document.getElementById('card-cvc').value
                }
            };
            
            const response = await fetch(API_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${token}`
                },
                body: JSON.stringify(paymentData)
            });

            const result = await response.json();
            const msgEl = document.getElementById('form-message');

            if (result.success) {
                msgEl.className = 'success';
                msgEl.textContent = 'Payment successful! Your booking is confirmed.';
                msgEl.style.display = 'block';
                sessionStorage.removeItem('bookingDetails');
                sessionStorage.removeItem('moveDetails');
                setTimeout(() => window.location.href = 'rider_dashboard.html', 3000);
            } else {
                msgEl.className = 'error';
                msgEl.textContent = result.message || 'Payment failed. Please try again.';
                msgEl.style.display = 'block';
                payButton.disabled = false;
                payButton.textContent = `Pay ${bookingDetails.amount.toFixed(2)}`;
            }
        });
    }
});