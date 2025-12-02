document.addEventListener('DOMContentLoaded', function() {
    if (typeof ce_feedback === 'undefined') {
        console.error('CE Feedback: Configuration not found');
        return;
    }

    // Log configuration for debugging
    console.log('CE Feedback Configuration:', {
        redirect_high: ce_feedback.redirect_high,
        redirect_four: ce_feedback.redirect_four,
        home_url: ce_feedback.home_url
    });

    const stars = document.querySelectorAll('.ce-star');
    const formContainer = document.querySelector('.ce-feedback-form');
    const feedbackForm = document.querySelector('#ce-feedback-form');
    const step1 = document.querySelector('.ce-step-1');
    const step2 = document.querySelector('.ce-step-2');
    const descriptionField = document.querySelector('#description');
    const charCount = document.querySelector('.char-count');
    const maxChars = ce_feedback.max_chars || 2500; // Fixed: matches PHP validation

    // Create loader element
    const loader = document.createElement('div');
    loader.className = 'loader';
    loader.innerHTML = `
        <div class="loader-content">
            <div class="loader-spinner"></div>
            <div class="loader-text">Sending your feedback...</div>
        </div>
    `;
    document.body.appendChild(loader);

    // Initialize character count
    if (descriptionField && charCount) {
        charCount.textContent = `0/${maxChars}`;
    }

    // Star hover and selection functionality
    stars.forEach((star, index) => {
        star.addEventListener('mouseenter', function() {
            const rating = parseInt(this.getAttribute('data-rating'));
            stars.forEach(s => {
                const starRating = parseInt(s.getAttribute('data-rating'));
                if (starRating <= rating) {
                    s.classList.add('hovered');
                }
            });
        });

        star.addEventListener('mouseleave', function() {
            stars.forEach(s => s.classList.remove('hovered'));
        });

        star.addEventListener('click', function() {
            const rating = parseInt(this.getAttribute('data-rating'));
            console.log('Selected rating:', rating);
            
            stars.forEach(s => {
                const starRating = parseInt(s.getAttribute('data-rating'));
                if (starRating <= rating) {
                    s.classList.add('selected');
                } else {
                    s.classList.remove('selected');
                }
            });

            // Store rating in hidden input
            const ratingInput = document.querySelector('#ce-feedback-rating');
            if (ratingInput) {
                ratingInput.value = rating;
            }

            // Handle redirection based on rating
            if (rating === 5 && ce_feedback.redirect_high && ce_feedback.redirect_high.trim() !== '') {
                console.log('Redirecting to high rating URL:', ce_feedback.redirect_high);
                window.location.href = ce_feedback.redirect_high;
            } else if (rating === 4 && ce_feedback.redirect_four && ce_feedback.redirect_four.trim() !== '') {
                console.log('Redirecting to four star URL:', ce_feedback.redirect_four);
                window.location.href = ce_feedback.redirect_four;
            } else {
                console.log('No valid redirect URL, showing feedback form');
                step1.style.display = 'none';
                step2.style.display = 'block';
            }
        });
    });

    // Character count update
    if (descriptionField) {
        descriptionField.addEventListener('input', function() {
            const currentLength = this.value.length;
            if (charCount) {
                charCount.textContent = `${currentLength}/${maxChars}`;
            }
            // Enforce max length
            if (currentLength > maxChars) {
                this.value = this.value.substring(0, maxChars);
                if (charCount) {
                    charCount.textContent = `${maxChars}/${maxChars}`;
                }
            }
        });
    }

    // Form submission
    if (feedbackForm) {
        feedbackForm.addEventListener('submit', function(e) {
            e.preventDefault();
            
            // Show loader
            loader.style.display = 'flex';

            // Validate required fields
            const requiredFields = feedbackForm.querySelectorAll('[required]');
            let isValid = true;
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    field.classList.add('error');
                    isValid = false;
                } else {
                    field.classList.remove('error');
                }
            });

            if (!isValid) {
                loader.style.display = 'none';
                return;
            }

            // Prepare form data
            const formData = new FormData(feedbackForm);
            formData.append('action', 'ce_feedback_submit');
            formData.append('nonce', ce_feedback.nonce);

            // Submit form via AJAX
            fetch(ce_feedback.ajax_url, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
            .then(response => response.json())
            .then(data => {
                loader.style.display = 'none';
                if (data.success) {
                    // Show success message
                    const successMessage = data.data && data.data.message ? data.data.message : 'Thank you for your feedback!';
                    const redirectUrl = (data.data && data.data.redirect) ? data.data.redirect : (ce_feedback.home_url || window.location.origin + '/');
                    
                    formContainer.innerHTML = '<div style="text-align: center; padding: 40px;"><h3 style="color: #4CAF50; margin-bottom: 20px;">✓ ' + successMessage + '</h3><p style="color: #666;">Redirecting you to the home page...</p></div>';
                    
                    // Redirect to home page immediately - use window.location.replace for immediate redirect
                    setTimeout(() => {
                        window.location.replace(redirectUrl);
                    }, 1000);
                } else {
                    // Use textContent instead of innerHTML to prevent XSS
                    let errorMessage = document.querySelector('.ce-error-message');
                    if (!errorMessage) {
                        errorMessage = document.createElement('div');
                        errorMessage.className = 'ce-error-message';
                        errorMessage.style.cssText = 'color: #ff0000; font-size: 0.9rem; margin-top: 10px; padding: 10px; background-color: #ffe6e6; border-radius: 4px;';
                        feedbackForm.insertBefore(errorMessage, feedbackForm.firstChild);
                    }
                    errorMessage.textContent = data.data || 'An error occurred. Please try again.';
                    errorMessage.style.display = 'block';
                    
                    // Scroll to error message
                    errorMessage.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            })
            .catch(() => {
                loader.style.display = 'none';
                let errorMessage = document.querySelector('.ce-error-message');
                if (!errorMessage) {
                    errorMessage = document.createElement('div');
                    errorMessage.className = 'ce-error-message';
                    feedbackForm.appendChild(errorMessage);
                }
                errorMessage.textContent = 'An error occurred. Please try again.';
                errorMessage.style.display = 'block';
            });
        });
    }
});
