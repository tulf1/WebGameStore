// Author: Saud Alshahrani 
// shared by every page, admin and store (loaded before the page scripts):

// esc for close
const escapeStack = [];
function onEscape(close) {
  escapeStack.push(close);
  return () => {
    const i = escapeStack.lastIndexOf(close);
    if (i !== -1) escapeStack.splice(i, 1);
  };
}
document.addEventListener("keydown", (e) => {
  if (e.key !== "Escape" || !escapeStack.length) return;
  e.preventDefault();
  e.stopPropagation();
  escapeStack.pop()();
}, true);

// dropdowns Tom Select library CDN
const dropdowns = [];

// tom select loads with async 
function whenTomSelect(fn) {
  if (typeof TomSelect !== "undefined") return fn();
  const tag = document.getElementById("tomSelectJs");
  if (tag) tag.addEventListener("load", fn, { once: true });
}

function initDropdown(select, { variant = "", prefix = "", floating = false, multiple = false, placeholder = "" } = {}) {
  if (select.tomselect) return select.tomselect;
  if (typeof TomSelect === "undefined") {
    whenTomSelect(() => initDropdown(select, { variant, prefix, floating, multiple, placeholder }));
    return null; // CDN didn't load the normal <select> still works
  }

  const empty = select.querySelector('option[value=""]');
  const settings = {
    allowEmptyOption: !!prefix,          
    maxOptions: null,                    
    copyClassesToDropdown: false,
    placeholder: placeholder || (empty && !prefix ? empty.text : ""),
  };
  if (floating) settings.dropdownParent = "body";       
  if (multiple) settings.plugins = ["remove_button"]; 
  else settings.controlInput = null;                  
  if (prefix) settings.render = { item: (data, escape) => `<div><span class="dd-prefix">${escape(prefix)}:</span>${escape(data.text)}</div>` };

  const ts = new TomSelect(select, settings);

  // drop the classes copied from the <select>
  ts.wrapper.classList.remove(...select.className.split(/\s+/).filter(Boolean));
  ts.wrapper.classList.add("gs-dd");
  if (variant) {
    ts.wrapper.classList.add("gs-dd-" + variant);
    ts.dropdown.classList.add("gs-dd-menu-" + variant);
  }

  // label and error message 
  const node = ts.focus_node;
  const label = document.querySelector(`label[for="${select.id}"]`);
  if (label) {
    if (!label.id) label.id = select.id + "Label";
    if (!node.id) node.id = select.id + "-ts";
    node.setAttribute("aria-labelledby", label.id);
    label.htmlFor = node.id;
    label.addEventListener("click", () => ts.focus());
  }
  const describedBy = select.getAttribute("aria-describedby");
  if (describedBy) node.setAttribute("aria-describedby", describedBy);

  // red border when validation
  ts.syncState = () => {
    ts.wrapper.classList.toggle("is-invalid", select.getAttribute("aria-invalid") === "true");
    if (prefix) ts.wrapper.classList.toggle("is-filtered", select.value !== "");
  };
  new MutationObserver(ts.syncState).observe(select, { attributes: true, attributeFilter: ["aria-invalid"] });
  ts.on("change", ts.syncState);
  ts.syncState();

  // Choose text when nothing is picked 
  if (!multiple && settings.placeholder) ts.control.dataset.placeholder = settings.placeholder;
  ts.on("dropdown_open", () => placeDropdown(ts));
  closeDropdownOnEscape(ts);

  dropdowns.push(ts);
  return ts;
}

// Opens the list upward when there isn't enough room below it.
function placeDropdown(ts) {
  const list = ts.dropdown;
  list.classList.remove("opens-up");
  const box = ts.control.getBoundingClientRect();
  const below = window.innerHeight - box.bottom;
  if (below >= list.offsetHeight + 12 || box.top <= below) return; 
  list.classList.add("opens-up");
  if (ts.settings.dropdownParent) {
    list.style.top = box.top + window.scrollY - list.offsetHeight - 12 + "px";
  }
}

// Escape closes an open dropdown only 
function closeDropdownOnEscape(ts) {
  let release = null;
  ts.on("dropdown_open", () => (release = onEscape(() => ts.close())));
  ts.on("dropdown_close", () => release && release());
}

// a floating list closes when the page scrolls or resizes
["scroll", "resize"].forEach((type) =>
  window.addEventListener(type, (e) => {
    dropdowns.forEach((ts) => {
      if (ts.isOpen && ts.settings.dropdownParent && !(e.target instanceof Node && ts.dropdown.contains(e.target))) ts.close();
    });
  }, true)
);

// focuses a field 
function focusField(el) {
  if (el && el.tomselect) el.tomselect.focus();
  else if (el) el.focus();
}

// after code changed a <select> value
function refreshDropdowns() {
  dropdowns.forEach((ts) => {
    const select = ts.input;
    const value = select.multiple ? [...select.selectedOptions].map((o) => o.value) : select.value;
    ts.setValue(value, true);
    ts.syncState();
  });
}

// short message at the bottom of the screen
function showToast(text, isError = false, ms = 3500) {
  let box = document.getElementById("siteToast");
  if (!box) {
    box = document.createElement("div");
    box.id = "siteToast";
    box.className = "toast";
    box.setAttribute("role", "status");
    box.setAttribute("aria-live", "polite");
    document.body.append(box);
  }
  box.textContent = text;
  box.classList.toggle("is-error", !!isError);
  box.classList.add("is-shown");
  clearTimeout(showToast.timer);
  showToast.timer = setTimeout(() => box.classList.remove("is-shown"), ms);
}

// prices 
function formatCurrency(n) {
  return "SAR " + Number(n).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

// price with the riyal icon
function priceHtml(n) {
  const icon = document.querySelector('meta[name="riyal-icon"]')?.content || "";
  const amount = Number(n).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  return '<span class="price"><img class="riyal-icon" src="' + icon + '" alt="SAR">' + amount + "</span>";
}

// Author: Saud Alshahrani 
