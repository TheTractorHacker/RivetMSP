// Initialize Stripe.js
const stripe = Stripe(document.getElementById("stripe_publishable_key").value);

initialize();

// Fetch Checkout Session and retrieve the client secret
async function initialize() {
    const fetchClientSecret = async () => {
        // MSP-TENANT-6: POST with the portal CSRF token (read from the hidden input on the page)
        const csrf = document.getElementById("stripe_csrf_token");
        const body = new URLSearchParams();
        body.set("csrf_token", csrf ? csrf.value : "");
        const response = await fetch("/client/post.php?create_stripe_checkout", {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: body.toString(),
        });
        const { clientSecret } = await response.json();
        return clientSecret;
    };

    // Initialize Checkout
    const checkout = await stripe.initEmbeddedCheckout({
        fetchClientSecret,
    });

    // Mount Checkout
    checkout.mount('#checkout');
}
