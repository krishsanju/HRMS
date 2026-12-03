import { test, expect } from '../../fixtures/test';

test.describe('API Exception Handling (HRMS-32)', () => {
  test('API requests for a non-existent resource should receive a 404 JSON response', async ({ api }) => {
    const response = await api.get('/api/employees/999999', {
      headers: {
        Accept: 'application/json',
      },
    });

    expect(response.status()).toBe(404);
    await expect(response.json()).resolves.toEqual({
      message: 'Resource not found.',
    });
  });

  test('API requests to a protected route without authentication should receive a 401 JSON response', async ({ api }) => {
    const response = await api.get('/api/user', {
      headers: {
        Accept: 'application/json',
      },
    });

    expect(response.status()).toBe(401);
    await expect(response.json()).resolves.toEqual({
      message: 'Unauthenticated.',
    });
  });

  test('API requests with invalid data should receive a 422 JSON response with a structured error object', async ({ api }) => {
    const response = await api.post('/api/register', {
      headers: {
        Accept: 'application/json',
      },
      // Send data that will fail multiple validation rules
      data: {
        name: 'Test User',
        email: 'not-an-email',
        password: 'short',
        password_confirmation: 'different',
      },
    });

    expect(response.status()).toBe(422);
    const body = await response.json();

    // The top-level message is the first validation error encountered by Laravel.
    expect(body.message).toBe('The email field must be a valid email address.');

    // The errors object contains all validation failures.
    expect(body).toHaveProperty('errors');
    expect(body.errors).toHaveProperty('email');
    expect(body.errors).toHaveProperty('password');

    expect(body.errors.email).toEqual(['The email field must be a valid email address.']);

    // The order of password errors is not guaranteed, so check for presence.
    expect(body.errors.password).toEqual(expect.arrayContaining([
      'The password field must be at least 8 characters.',
      'The password field must match password confirmation.',
    ]));
    expect(body.errors.password.length).toBe(2);
  });
});
