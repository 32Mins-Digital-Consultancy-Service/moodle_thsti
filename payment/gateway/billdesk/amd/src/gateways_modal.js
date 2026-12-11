// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Starts a BillDesk payment by sending the user to pay.php, which creates the
 * order and forwards them to the BillDesk payment page.
 *
 * @module     paygw_billdesk/gateways_modal
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';

/**
 * Called by the core payment modal when the user chooses BillDesk.
 *
 * @param {string} component
 * @param {string} paymentArea
 * @param {number} itemId
 * @param {string} description
 * @returns {Promise} Never resolves, because the page navigates away.
 */
export const process = (component, paymentArea, itemId, description) => {
    const params = new URLSearchParams({
        component,
        paymentarea: paymentArea,
        itemid: itemId,
        description,
        sesskey: Config.sesskey,
    });
    window.location.href = `${Config.wwwroot}/payment/gateway/billdesk/pay.php?${params.toString()}`;
    return new Promise(() => null);
};
