// validate js input 
// Name : NASSER TURKI WAHBU 

function isBlank(value) {
  return String(value ?? "").trim() === "";
}

// The field's error element
function errorElementFor(input) {
  return document.getElementById((input.getAttribute("aria-describedby") || "").split(" ")[0]);
}

// shows an error message 
function showFieldError(input, message) {
  const errorEl = errorElementFor(input);
  input.setAttribute("aria-invalid", "true");
  if (errorEl) errorEl.textContent = message;
}

// Clears a field's error message 
function clearFieldError(input) {
  const errorEl = errorElementFor(input);
  input.removeAttribute("aria-invalid");
  if (errorEl) errorEl.textContent = "";
}

// required-field checks
function validateRequired(input, message) {
  if (isBlank(input.value)) {
    showFieldError(input, message);
    return false;
  }
  clearFieldError(input);
  return true;
}

// max-length checks
function validateMaxLength(input, max, message) {
  if (input.value.length > max) {
    showFieldError(input, message);
    return false;
  }
  return true;
}

// check number
function isWholeNumber(value) {
  return /^\d+$/.test(String(value ?? "").trim());
}

// check email
function isValidEmail(value) {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value ?? "").trim());
}

// price DECIMAL(6,2) more than 0, up to 9999.99 .2
function validatePrice(input) {
  const value = input.value.trim();
  if (!validateRequired(input, "Enter a price.")) return false;
  if (!/^\d{1,4}(\.\d{1,2})?$/.test(value)) {
    showFieldError(input, "Price must be a number up to 9999.99 with at most 2 decimals.");
    return false;
  }
  if (Number(value) <= 0) {
    showFieldError(input, "Price must be more than 0.");
    return false;
  }
  clearFieldError(input);
  return true;
}

// stock number from 0 to 100,000. 
function validateStock(input) {
  const value = input.value.trim();
  if (!validateRequired(input, "Enter the stock quantity.")) return false;
  if (!/^\d+$/.test(value)) {
    showFieldError(input, "Stock must be a whole number, 0 or more.");
    return false;
  }
  if (Number(value) > 100000) {
    showFieldError(input, "Stock must be 100,000 or less.");
    return false;
  }
  clearFieldError(input);
  return true;
}

// cover img only 2mb size
function validateImageFile(input, maxBytes = 2 * 1024 * 1024) {
  const file = input.files && input.files[0];
  if (!file) return true;
  let message = "";
  if (!["image/jpeg", "image/png", "image/webp"].includes(file.type)) message = "Only JPG, PNG or WebP images are allowed.";
  else if (file.size > maxBytes) message = "The image is larger than 2 MB.";
  if (message) {
    input.value = "";
    showFieldError(input, message);
    return false;
  }
  clearFieldError(input);
  return true;
}


function validateKSAPhone(value) {
  let digits = String(value ?? "").trim();
  if (!isWholeNumber(digits)) return "";
  // remove the 0 if start with 0 not 5
  digits = digits.replace(/^(966|0)(?=5\d{8}$)/, "");
  return /^5\d{8}$/.test(digits) ? digits : "";
}

// check it a number
function validatePhone(input, message) {
  const clean = validateKSAPhone(input.value);
  if (!clean) {
    showFieldError(input, message || "Enter the 9 digits after +966, starting with 5, like 512345678.");
    return false;
  }
  input.value = clean;
  clearFieldError(input);
  return true;
}


// search valid
function validateSearchQuery(input, max, min = 1) {
  const length = input.value.trim().length;
  if (min > 0 && !validateRequired(input, "Type a game name to search.")) return false;
  if (length > 0 && length < min) {
    showFieldError(input, "Type at least " + min + " characters.");
    return false;
  }
  if (!validateMaxLength(input, max, "Search text must be " + max + " characters or fewer.")) return false;
  clearFieldError(input);
  return true;
}

// email format 
function validateEmail(input) {
  if (!isValidEmail(input.value)) {
    showFieldError(input, "Please enter a valid email address.");
    return false;
  }
  clearFieldError(input);
  return true;
}

// min-length checks
function validateMinLength(input, min, message) {
  if (input.value.length < min) {
    showFieldError(input, message);
    return false;
  }
  return true;
}

// valid quantity number
function validateQuantity(input, max, tooMany) {
  if (!validateRequired(input, "Enter a quantity.")) return false;
  const qty = isWholeNumber(input.value) ? parseInt(input.value, 10) : 0;
  if (qty < 1) {
    showFieldError(input, "Quantity must be a whole number of 1 or more.");
    return false;
  }
  if (qty > max) {
    showFieldError(input, tooMany || "Only " + max + " left in stock.");
    return false;
  }
  clearFieldError(input);
  return true;
}

// make field focus and invalid
function focusFirstInvalid(form) {
  const field = form.querySelector('[aria-invalid="true"]');
  if (field) field.focus();
}
 
// game name
function validateProductName(input) {
  return validateRequired(input, "Enter the game name.")
    && validateMaxLength(input, 150, "Game name must be 150 characters or fewer.");
}

// description
function validateDescription(input) {
  if (!validateMaxLength(input, 2000, "Description must be 2,000 characters or fewer.")) return false;
  clearFieldError(input);
  return true;
}

// a dropdown that must have a choice
function validateChoice(select, message) {
  if (!select.value) {
    showFieldError(select, message);
    return false;
  }
  clearFieldError(select);
  return true;
}

// national address: 4 letters then 4 numbers
const SHORT_ADDRESS = /^[A-Z]{4}\d{4}$/;            
const SHORT_ADDRESS_MSG = "The national address is 4 letters then 4 numbers, like RAAA2919.";

// national address box empty is fine when it isn't required
function validateShortAddress(input, required) {
  if (isBlank(input.value)) {
    if (required) return validateRequired(input, "Please enter your national address.");
    clearFieldError(input);
    return true;
  }
  if (!SHORT_ADDRESS.test(input.value)) {
    showFieldError(input, SHORT_ADDRESS_MSG);
    return false;
  }
  clearFieldError(input);
  return true;
}
