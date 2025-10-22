/**
 * File: calculator.js
 * Purpose: Provides functions for calculating ride costs and Promover fees.
 * This is a client-side library to be used by other scripts like booking.js.
 */

const appConfig = {
    SERVICE_FEE: 10,
    FUEL_PRICE: 1.5, // Placeholder price per liter
    VEHICLE_FEE: {
        van: 100,
        truck: 200
    },
    LOADING_HELP_FEE: 50
};

/**
 * Mocks a mapping API call to get route distance and average bus fare.
 * In a real application, replace this with a fetch() call to Google Maps, OpenStreetMap, etc.
 * @param {string} origin - The starting point.
 * @param {string} destination - The ending point.
 * @returns {Promise<Object>} A promise that resolves with distance (km) and bus fare.
 */
async function getRouteDetails(origin, destination) {
    console.log(`Fetching route details for ${origin} to ${destination}`);
    // IMPORTANT: Replace this with a real API call.
    // The values here are for demonstration purposes.
    return new Promise(resolve => {
        setTimeout(() => {
            resolve({
                distance: 350, // in kilometers
                tolls: 15,
                averageBusFare: 40 
            });
        }, 500);
    });
}

/**
 * Calculates the cost for a RideShare trip.
 * @param {Object} tripData - Contains route and vehicle information.
 * @param {number} tripData.distance - The trip distance in km.
 * @param {number} tripData.tolls - The total toll cost for the route.
 * @param {number} tripData.fuelConsumption - Vehicle's L/100km.
 * @param {number} tripData.passengers - The number of paying passengers (1 or 2).
 * @param {number} tripData.averageBusFare - The cap for a single passenger.
 * @returns {Object} An object containing the detailed cost breakdown per passenger.
 */
function calculateRideCost({ distance, tolls, fuelConsumption, passengers, averageBusFare }) {
    // 1. Calculate total fuel cost
    const litersNeeded = (distance / 100) * fuelConsumption;
    const totalFuelCost = litersNeeded * appConfig.FUEL_PRICE;

    // 2. Calculate total trip cost (driver's expenses)
    const totalTripCost = totalFuelCost + tolls;
    
    let costPerPassenger = 0;

    // 3. Apply passenger split rules
    if (passengers >= 2) {
        costPerPassenger = totalTripCost / passengers;
    } else { // Assumes 1 passenger
        costPerPassenger = totalTripCost;
        // 4. Apply bus fare cap for single riders
        if (costPerPassenger > averageBusFare) {
            costPerPassenger = averageBusFare;
        }
    }

    // 5. Add fixed service fee
    const serviceFee = appConfig.SERVICE_FEE;
    const finalPrice = costPerPassenger + serviceFee;

    return {
        fuelCost: parseFloat(totalFuelCost.toFixed(2)),
        tolls: parseFloat(tolls.toFixed(2)),
        tripCostPerPassenger: parseFloat(costPerPassenger.toFixed(2)),
        serviceFee: parseFloat(serviceFee.toFixed(2)),
        total: parseFloat(finalPrice.toFixed(2))
    };
}

/**
 * Calculates the cost for a Promover booking.
 * @param {string} vehicleType - 'van' or 'truck'.
 * @param {boolean} needsLoadingHelp - If the user requested loading help.
 * @returns {Object} An object with the detailed cost breakdown.
 */
function calculateMoveCost(vehicleType, needsLoadingHelp) {
    const vehicleFee = appConfig.VEHICLE_FEE[vehicleType] || 0;
    const loadingFee = needsLoadingHelp ? appConfig.LOADING_HELP_FEE : 0;
    const serviceFee = appConfig.SERVICE_FEE;
    const total = vehicleFee + loadingFee + serviceFee;

    return {
        vehicleFee: parseFloat(vehicleFee.toFixed(2)),
        loadingFee: parseFloat(loadingFee.toFixed(2)),
        serviceFee: parseFloat(serviceFee.toFixed(2)),
        total: parseFloat(total.toFixed(2))
    };
}