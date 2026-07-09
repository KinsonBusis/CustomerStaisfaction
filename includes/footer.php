</main>
    <footer>
        <p>&copy; <?php echo date('Y'); ?> Customer Satisfaction Feedback System. All rights reserved.</p>
        <p style="margin-top: 0.5rem; font-size: 0.9rem; opacity: 0.8;">
            "Salamat sa imong Feedback"
        </p>
    </footer>
    <script>
        // Simple form validation
        document.addEventListener('DOMContentLoaded', function() {
            const forms = document.querySelectorAll('form');
            forms.forEach(form => {
                form.addEventListener('submit', function(e) {
                    const inputs = this.querySelectorAll('input[required]');
                    let valid = true;
                    
                    inputs.forEach(input => {
                        if (!input.value.trim()) {
                            valid = false;
                            input.classList.add('error');
                            if (!input.nextElementSibling || !input.nextElementSibling.classList.contains('error-message')) {
                                const errorMsg = document.createElement('div');
                                errorMsg.className = 'error-message';
                                errorMsg.textContent = 'This field is required';
                                input.parentNode.insertBefore(errorMsg, input.nextSibling);
                            }
                        } else {
                            input.classList.remove('error');
                            const errorMsg = input.nextElementSibling;
                            if (errorMsg && errorMsg.classList.contains('error-message')) {
                                errorMsg.remove();
                            }
                        }
                    });
                    
                    if (!valid) {
                        e.preventDefault();
                    }
                });
            });
        });
    </script>
</body>
</html>